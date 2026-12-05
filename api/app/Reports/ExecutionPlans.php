<?php

declare(strict_types=1);

namespace App\Reports;

use Closure;
use DOMDocument;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use PDO;
use RuntimeException;

/**
 * Saves each dialect's execution plan of the report queries to app/Reports/plans/<connection>/
 * (docs/DB_PORTABILITY.md). The plans run the queries for real, on the owner connection: SQL
 * Server needs SHOWPLAN, which the app role doesn't have.
 */
final class ExecutionPlans
{
    public const string DIR = 'app/Reports/plans';

    /** @param  string|null  $root  where the plans go; by default DIR, next to the queries */
    public function __construct(private readonly ?string $root = null) {}

    /**
     * Runs $reports, explains every query they ran, and returns the files written.
     *
     * @param  Closure(SqlFileReportQueries): mixed  $reports
     * @return list<string> the files written
     */
    public function save(Closure $reports): array
    {
        /** @var SqlFileReportQueries $queries every dialect's queries are SQL files */
        $queries = app(ReportQueries::class);

        $db = DB::connection('owner');
        $this->refreshStatistics($db);
        $name = config()->string('database.default');
        $dir = ($this->root ?? base_path(self::DIR))."/{$name}";
        if (! is_dir($dir) && ! mkdir($dir, 0775, true)) {
            throw new RuntimeException("Can't create {$dir}.");
        }

        $written = [];
        foreach ($queries->capture($reports) as $query) {
            [$extension, $plan] = $this->explain($db, $query['sql'], $query['bindings']);
            $path = "{$dir}/{$query['report']}.{$extension}";
            file_put_contents($path, rtrim($plan)."\n");
            $written[] = $path;
        }

        return $written;
    }

    /** Fresh statistics, so the plan is the one the optimizer picks for the data as it is. */
    private function refreshStatistics(Connection $db): void
    {
        match ($db->getDriverName()) {
            'pgsql' => $db->statement('VACUUM ANALYZE invoices, orders, customers'), // VACUUM: index-only scans need the visibility map, as autovacuum keeps it
            'mysql', 'mariadb' => $db->select('ANALYZE TABLE invoices, orders, customers'),
            'sqlsrv' => array_map(fn (string $t) => $db->statement("UPDATE STATISTICS {$t} WITH FULLSCAN"), ['invoices', 'orders', 'customers']),
            default => throw new RuntimeException("No plans for {$db->getDriverName()}."),
        };
    }

    /**
     * @param  array<string, string>  $bindings
     * @return array{string, string} file extension and the plan
     */
    private function explain(Connection $db, string $sql, array $bindings): array
    {
        return match ($db->getDriverName()) {
            'pgsql' => ['txt', implode("\n", array_map(fn (object $r): string => self::column($r, 'QUERY PLAN'), $db->select("EXPLAIN (ANALYZE, BUFFERS) {$sql}", $bindings)))],
            'mysql' => ['txt', self::column($db->select("EXPLAIN ANALYZE {$sql}", $bindings)[0] ?? null, 'EXPLAIN')],
            'mariadb' => ['json', self::prettyJson(self::column($db->select("ANALYZE FORMAT=JSON {$sql}", $bindings)[0] ?? null, 'ANALYZE'))],
            'sqlsrv' => ['xml', $this->showplan($db->getPdo(), $sql, $bindings)],
            default => throw new RuntimeException("No plans for {$db->getDriverName()}."),
        };
    }

    /**
     * SQL Server's actual plan: with STATISTICS XML on, the plan follows the rows as a
     * second result set.
     *
     * @param  array<string, string>  $bindings
     */
    private function showplan(PDO $pdo, string $sql, array $bindings): string
    {
        $pdo->exec('SET STATISTICS XML ON');
        try {
            $statement = $pdo->prepare($sql);
            $statement->execute($bindings);
            $statement->fetchAll();
            $statement->nextRowset();
            $xml = $statement->fetchColumn();
        } finally {
            $pdo->exec('SET STATISTICS XML OFF');
        }
        if (! is_string($xml)) {
            throw new RuntimeException('SQL Server returned no plan.');
        }

        $document = new DOMDocument;
        $document->preserveWhiteSpace = false;
        $document->formatOutput = true;
        $document->loadXML($xml);

        return (string) $document->saveXML();
    }

    private static function column(?object $row, string $column): string
    {
        $value = $row === null ? null : ((array) $row)[$column] ?? null;

        return is_string($value) ? $value : throw new RuntimeException("The plan has no {$column} column.");
    }

    private static function prettyJson(string $json): string
    {
        return (string) json_encode(json_decode($json, flags: JSON_THROW_ON_ERROR), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }
}
