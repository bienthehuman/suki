<?php

declare(strict_types=1);

namespace App\Policies;

use App\Auth\Permission;
use App\Models\User;

/** The raw audit log is for admins (docs/RBAC.md). An order's history is curated and follows the order's own scope. */
final class AuditLogPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission(Permission::AuditView);
    }
}
