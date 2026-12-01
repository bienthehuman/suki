<?php

declare(strict_types=1);

namespace App\Actions\Orders;

use App\Auth\Role;
use App\Models\Customer;
use App\Models\Order;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** Who may touch which order (docs/RBAC.md). Scope first: an order outside it looks missing. */
final class OrderAccess
{
    /** @param string $ability a method of OrderPolicy */
    public function find(User $actor, int $orderId, string $ability): Order
    {
        $order = $this->visible($actor)->findOrFail($orderId);

        Gate::forUser($actor)->authorize($ability, $order);

        return $order;
    }

    /** For packing and shipping: warehouse staff see the orders their warehouse has a pick list for. */
    public function findForWarehouse(User $actor, int $orderId): Order
    {
        $orders = $actor->role === Role::Warehouse
            ? Order::query()->where('warehouse_id', $actor->warehouse_id)->whereExists(fn (QueryBuilder $lists) => $lists->from('pick_lists')->whereColumn('pick_lists.order_id', 'orders.id'))
            : $this->visible($actor);
        $order = $orders->findOrFail($orderId);

        Gate::forUser($actor)->authorize('fulfil', $order);

        return $order;
    }

    /** @return Builder<Order> */
    public function visible(User $actor): Builder
    {
        $orders = Order::query();

        return match ($actor->role) {
            Role::Admin, Role::SalesManager => $orders,
            Role::SalesRep => $orders->whereHas('customer', fn (Builder $customers) => $customers->where('sales_rep_id', $actor->id)),
            Role::Customer => $orders->where('customer_id', $actor->customer_id),
            Role::Warehouse => $orders->whereRaw('1 = 0'), // sees pick lists, not orders
        };
    }

    /** The customer a new order is for. One the actor can't order for looks like one that doesn't exist. */
    public function customerFor(User $actor, ?int $customerId): int
    {
        Gate::forUser($actor)->authorize('create', Order::class);

        if ($actor->role === Role::Customer) {
            $allowed = $customerId === null || $customerId === $actor->customer_id;
            $customerId = $actor->customer_id;
        } else {
            $allowed = $customerId !== null && Customer::query()->whereKey($customerId)->where('sales_rep_id', $actor->id)->exists();
        }

        return $allowed && $customerId !== null ? $customerId : throw ValidationException::withMessages(['customer_id' => 'Choose one of your customers.']);
    }
}
