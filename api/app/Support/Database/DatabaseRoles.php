<?php

declare(strict_types=1);

namespace App\Support\Database;

use Illuminate\Database\Connection;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\QueryException;
use InvalidArgumentException;

/**
 * Creates the two database roles and keeps the app role's grants correct.
 *
 * - owner: owns the schema; migrations run as this role.
 * - app:   what the running app uses. Full DML on every table except the
 *          append-only ones (config database.append_only), where it may only
 *          SELECT and INSERT.
 *
 * See docs/ARCHITECTURE.md (Database roles) and docs/DB_PORTABILITY.md (Grants).
 */
final class DatabaseRoles
{
    public function __construct(private readonly DatabaseManager $db) {}

    /**
     * Create the database and both roles if they don't exist. Runs as the
     * server superuser (the `root` connection). Safe to run repeatedly.
     */
    public function bootstrap(string $database): void
    {
        $root = $this->db->connection('root');
        $owner = $this->credentials('owner');
        $app = $this->credentials($this->appConnection());
        $this->assertIdentifier($database);

        match ($root->getDriverName()) {
            'mysql', 'mariadb' => $this->bootstrapMysql($root, $database, $owner, $app),
            'pgsql' => $this->bootstrapPgsql($root, $database, $owner, $app),
            'sqlsrv' => $this->bootstrapSqlsrv($root, $database, $owner, $app),
            default => null,
        };

        $this->db->purge('root');
    }

    /**
     * Grant the app role its rights on every existing table. Runs as owner,
     * after every migration run, because migrate:fresh recreates tables.
     */
    public function applyGrants(): void
    {
        $owner = $this->db->connection('owner');
        $app = $this->credentials($this->appConnection())['username'];

        if ($app === $owner->getConfig('username')) {
            return; // single-role setup (e.g. SQLite): nothing to restrict
        }

        /** @var list<string> $appendOnly */
        $appendOnly = config('database.append_only', []);

        match ($owner->getDriverName()) {
            'mysql', 'mariadb' => $this->grantMysql($owner, $app, $appendOnly),
            'pgsql' => $this->grantPgsql($owner, $app, $appendOnly),
            'sqlsrv' => $this->grantSqlsrv($owner, $app, $appendOnly),
            default => null,
        };
    }

    /** @param array{username: string, password: string} $owner
     *  @param array{username: string, password: string} $app */
    private function bootstrapMysql(Connection $root, string $database, array $owner, array $app): void
    {
        $root->unprepared("CREATE DATABASE IF NOT EXISTS `{$database}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");

        foreach ([$owner, $app] as $role) {
            $user = "'{$role['username']}'@'%'";
            $password = $this->quote($root, $role['password']);
            $root->unprepared("CREATE USER IF NOT EXISTS {$user} IDENTIFIED BY {$password}");
            $root->unprepared("ALTER USER {$user} IDENTIFIED BY {$password}");
        }

        $root->unprepared("GRANT ALL PRIVILEGES ON `{$database}`.* TO '{$owner['username']}'@'%' WITH GRANT OPTION");
        // MySQL refuses a connection without some database-level right. The app may
        // read every table anyway; writes are granted per table in applyGrants().
        $root->unprepared("GRANT SELECT ON `{$database}`.* TO '{$app['username']}'@'%'");
    }

    /** @param array{username: string, password: string} $owner
     *  @param array{username: string, password: string} $app */
    private function bootstrapPgsql(Connection $root, string $database, array $owner, array $app): void
    {
        foreach ([$owner, $app] as $role) {
            $exists = $root->selectOne('SELECT 1 AS found FROM pg_roles WHERE rolname = ?', [$role['username']]);
            $verb = $exists === null ? 'CREATE ROLE' : 'ALTER ROLE';
            $root->unprepared("{$verb} \"{$role['username']}\" LOGIN PASSWORD ".$this->quote($root, $role['password']));
        }

        if ($root->selectOne('SELECT 1 AS found FROM pg_database WHERE datname = ?', [$database]) === null) {
            $root->unprepared("CREATE DATABASE \"{$database}\" OWNER \"{$owner['username']}\" ENCODING 'UTF8'");
        }
    }

    /** @param array{username: string, password: string} $owner
     *  @param array{username: string, password: string} $app */
    private function bootstrapSqlsrv(Connection $root, string $database, array $owner, array $app): void
    {
        foreach ([$owner, $app] as $role) {
            $password = 'N'.$this->quote($root, $role['password']);
            $exists = $root->selectOne('SELECT 1 AS found FROM sys.server_principals WHERE name = ?', [$role['username']]);
            $root->unprepared($exists === null
                ? "CREATE LOGIN [{$role['username']}] WITH PASSWORD = {$password}, CHECK_POLICY = OFF"
                : "ALTER LOGIN [{$role['username']}] WITH PASSWORD = {$password}");
        }

        /** @var object{id: int|null}|null $row */
        $row = $root->selectOne('SELECT DB_ID(?) AS id', [$database]);
        if ($row?->id === null) {
            $root->unprepared("CREATE DATABASE [{$database}]");
        }

        $root->unprepared("USE [{$database}]");
        foreach ([$owner, $app] as $role) {
            $root->unprepared("IF USER_ID(N'{$role['username']}') IS NULL CREATE USER [{$role['username']}] FOR LOGIN [{$role['username']}]");
        }
        $root->unprepared("ALTER ROLE db_owner ADD MEMBER [{$owner['username']}]");
        $root->unprepared('USE [master]');

        // Set it either way, so a database left on by an earlier run goes back to the strict default.
        $on = (bool) config('database.connections.sqlsrv.read_committed_snapshot');
        /** @var object{is_on: bool|int|string}|null $current */
        $current = $root->selectOne('SELECT is_read_committed_snapshot_on AS is_on FROM sys.databases WHERE name = ?', [$database]);
        if ((bool) $current?->is_on !== $on) {
            // Needs the database to itself for a moment. Dev and CI only, like the rest of bootstrap.
            $root->unprepared("ALTER DATABASE [{$database}] SET READ_COMMITTED_SNAPSHOT ".($on ? 'ON' : 'OFF').' WITH ROLLBACK IMMEDIATE');
        }
    }

    /** @param list<string> $appendOnly */
    private function grantMysql(Connection $owner, string $app, array $appendOnly): void
    {
        $database = (string) $owner->getDatabaseName();
        $user = "'{$app}'@'%'";

        foreach ($this->tables($owner, 'SELECT table_name AS name FROM information_schema.tables WHERE table_schema = DATABASE() AND table_type = \'BASE TABLE\'') as $table) {
            // MySQL keeps table grants after DROP TABLE, so reset before granting.
            try {
                $owner->unprepared("REVOKE ALL PRIVILEGES ON `{$database}`.`{$table}` FROM {$user}");
            } catch (QueryException) {
                // no grant existed yet
            }

            $rights = in_array($table, $appendOnly, true) ? 'SELECT, INSERT' : 'SELECT, INSERT, UPDATE, DELETE';
            $owner->unprepared("GRANT {$rights} ON `{$database}`.`{$table}` TO {$user}");
        }
    }

    /** @param list<string> $appendOnly */
    private function grantPgsql(Connection $owner, string $app, array $appendOnly): void
    {
        $owner->unprepared("GRANT USAGE ON SCHEMA public TO \"{$app}\"");
        $owner->unprepared("GRANT SELECT, INSERT, UPDATE, DELETE ON ALL TABLES IN SCHEMA public TO \"{$app}\"");
        $owner->unprepared("GRANT USAGE, SELECT ON ALL SEQUENCES IN SCHEMA public TO \"{$app}\"");

        $tables = $this->tables($owner, "SELECT tablename AS name FROM pg_tables WHERE schemaname = 'public'");
        foreach (array_intersect($appendOnly, $tables) as $table) {
            $owner->unprepared("REVOKE UPDATE, DELETE, TRUNCATE ON \"{$table}\" FROM \"{$app}\"");
        }
    }

    /** @param list<string> $appendOnly */
    private function grantSqlsrv(Connection $owner, string $app, array $appendOnly): void
    {
        $owner->unprepared("GRANT SELECT, INSERT, UPDATE, DELETE ON SCHEMA::[dbo] TO [{$app}]");

        $tables = $this->tables($owner, "SELECT name FROM sys.tables WHERE schema_id = SCHEMA_ID('dbo')");
        foreach (array_intersect($appendOnly, $tables) as $table) {
            $owner->unprepared("DENY UPDATE, DELETE ON [dbo].[{$table}] TO [{$app}]");
        }
    }

    /** @return list<string> */
    private function tables(Connection $connection, string $sql): array
    {
        return array_values(array_map(
            fn (object $row): string => $this->assertIdentifier((string) $row->name), // @phpstan-ignore property.notFound
            $connection->select($sql),
        ));
    }

    /** @return array{username: string, password: string} */
    private function credentials(string $connection): array
    {
        $username = $this->db->connection($connection)->getConfig('username');
        $password = $this->db->connection($connection)->getConfig('password');

        return [
            'username' => $this->assertIdentifier(is_string($username) ? $username : ''),
            'password' => is_string($password) ? $password : '',
        ];
    }

    private function appConnection(): string
    {
        $name = config('database.app_connection');

        return is_string($name) ? $name : $this->db->getDefaultConnection();
    }

    private function quote(Connection $connection, string $value): string
    {
        return $connection->getPdo()->quote($value);
    }

    private function assertIdentifier(string $name): string
    {
        if (preg_match('/^[A-Za-z_][A-Za-z0-9_]{0,62}$/', $name) !== 1) {
            throw new InvalidArgumentException("Unsafe database identifier: [{$name}]");
        }

        return $name;
    }
}
