<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Support\Database\DatabaseRoles;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('db:bootstrap {--database=* : Databases to create (default: the configured one)}')]
#[Description('Create the database(s) and the owner and app roles, as the server superuser (dev and CI only)')]
final class DatabaseBootstrap extends Command
{
    public function handle(DatabaseRoles $roles): int
    {
        /** @var list<string> $databases */
        $databases = $this->option('database');

        if ($databases === []) {
            $databases = [config()->string('database.connections.'.config()->string('database.app_connection').'.database')];
        }

        foreach ($databases as $database) {
            $roles->bootstrap($database);
            $this->components->info("Database [{$database}] and roles are ready.");
        }

        return self::SUCCESS;
    }
}
