<?php

declare(strict_types=1);

namespace App\Policies;

use App\Auth\Permission;
use App\Models\User;

/** Imports are for admins (docs/RBAC.md): they see every run, whoever started it. */
final class ImportRunPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission(Permission::ImportsRun);
    }

    public function create(User $user): bool
    {
        return $user->hasPermission(Permission::ImportsRun);
    }
}
