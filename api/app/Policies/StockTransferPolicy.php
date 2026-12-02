<?php

declare(strict_types=1);

namespace App\Policies;

use App\Auth\Permission;
use App\Models\StockTransfer;
use App\Models\User;

/** What a role may do to a transfer it can see (D25). Which ones it can see is TransferAccess's job, and comes first. */
final class StockTransferPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission(Permission::TransfersManage) || $user->hasPermission(Permission::TransfersShip);
    }

    public function view(User $user): bool
    {
        return $this->viewAny($user);
    }

    /** Create and cancel. */
    public function manage(User $user): bool
    {
        return $user->hasPermission(Permission::TransfersManage);
    }

    /** Only staff of the warehouse it leaves. */
    public function ship(User $user, StockTransfer $transfer): bool
    {
        return $user->hasPermission(Permission::TransfersShip) && $user->warehouse_id === $transfer->from_warehouse_id;
    }

    /** Only staff of the warehouse it arrives at. */
    public function receive(User $user, StockTransfer $transfer): bool
    {
        return $user->hasPermission(Permission::StockReceive) && $user->warehouse_id === $transfer->to_warehouse_id;
    }
}
