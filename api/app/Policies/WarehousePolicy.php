<?php

declare(strict_types=1);

namespace App\Policies;

use App\Auth\Permission;
use App\Models\User;

/** What a role may do (docs/RBAC.md). Customers don't see warehouses (D20). */
final class WarehousePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission(Permission::StockView);
    }

    public function create(User $user): bool
    {
        return $user->hasPermission(Permission::CatalogManage);
    }

    public function update(User $user): bool
    {
        return $user->hasPermission(Permission::CatalogManage);
    }
}
