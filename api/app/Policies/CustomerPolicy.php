<?php

declare(strict_types=1);

namespace App\Policies;

use App\Auth\Permission;
use App\Models\User;

/** What a role may do (docs/RBAC.md). */
final class CustomerPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission(Permission::CustomersView);
    }

    public function view(User $user): bool
    {
        return $user->hasPermission(Permission::CustomersView);
    }

    public function manage(User $user): bool
    {
        return $user->hasPermission(Permission::CustomersManage);
    }

    public function hold(User $user): bool
    {
        return $user->hasPermission(Permission::CustomersHold);
    }
}
