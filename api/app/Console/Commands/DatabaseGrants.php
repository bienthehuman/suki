<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Support\Database\DatabaseRoles;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('db:grants')]
#[Description('Re-apply the app role\'s table grants (runs automatically after migrations)')]
final class DatabaseGrants extends Command
{
    public function handle(DatabaseRoles $roles): int
    {
        $roles->applyGrants();
        $this->components->info('Grants applied.');

        return self::SUCCESS;
    }
}
