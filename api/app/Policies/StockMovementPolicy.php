<?php

declare(strict_types=1);

namespace App\Policies;

use App\Auth\Permission;
use App\Models\User;

/** What a role may do (docs/RBAC.md). */
final class StockMovementPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission(Permission::StockView);
    }

    public function receive(User $user): bool
    {
        return $user->hasPermission(Permission::StockReceive);
    }

    public function count(User $user): bool
    {
        return $user->hasPermission(Permission::StockCount);
    }

    public function adjust(User $user): bool
    {
        return $user->hasPermission(Permission::StockAdjust);
    }
}
