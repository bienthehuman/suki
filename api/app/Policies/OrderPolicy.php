<?php

declare(strict_types=1);

namespace App\Policies;

use App\Auth\Permission;
use App\Models\User;

/** What a role may do to an order it can see. Whether it can see it is OrderAccess's job, and comes first. */
final class OrderPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission(Permission::OrdersView);
    }

    public function view(User $user): bool
    {
        return $user->hasPermission(Permission::OrdersView);
    }

    public function create(User $user): bool
    {
        return $user->hasPermission(Permission::OrdersCreate);
    }

    public function update(User $user): bool
    {
        return $user->hasPermission(Permission::OrdersCreate);
    }

    /** Move a draft to another warehouse (D20). */
    public function changeWarehouse(User $user): bool
    {
        return $user->hasPermission(Permission::OrdersSetWarehouse);
    }

    public function submit(User $user): bool
    {
        return $user->hasPermission(Permission::OrdersSubmit);
    }

    /** Approve or reject. */
    public function decide(User $user): bool
    {
        return $user->hasPermission(Permission::OrdersApprove);
    }

    /** CancelOrder also refuses an owner once picking has started. */
    public function cancel(User $user): bool
    {
        return $user->hasPermission(Permission::OrdersCancelAny) || $user->hasPermission(Permission::OrdersCancelOwn);
    }

    /** Pack, unpack and ship. */
    public function fulfil(User $user): bool
    {
        return $user->hasPermission(Permission::OrdersPackShip);
    }

    public function invoice(User $user): bool
    {
        return $user->hasPermission(Permission::OrdersInvoice);
    }
}
