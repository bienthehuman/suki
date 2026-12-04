<?php

declare(strict_types=1);

namespace App\Actions\Returns;

use App\Actions\Orders\OrderAccess;
use App\Auth\Role;
use App\Domain\Orders\InvalidTransition;
use App\Domain\Orders\OrderStatus;
use App\Domain\Returns\ReturnStatus;
use App\Models\Order;
use App\Models\OrderReturn;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Who sees which return (docs/RBAC.md): sales managers all, warehouse staff their warehouse's.
 * Outside that, a return looks missing.
 */
final class ReturnAccess
{
    public function __construct(private readonly OrderAccess $orders) {}

    /** Orders whose goods can come back: shipped, invoiced or not. */
    public const array RETURNABLE = [OrderStatus::Shipped, OrderStatus::Invoiced];

    /** @param string $ability a method of OrderReturnPolicy */
    public function find(User $actor, int $returnId, string $ability): OrderReturn
    {
        $return = $this->visible($actor)->findOrFail($returnId);
        Gate::forUser($actor)->authorize($ability, $return);

        return $return;
    }

    /** @return Builder<OrderReturn> */
    public function visible(User $actor): Builder
    {
        $returns = OrderReturn::query();

        return match ($actor->role) {
            Role::SalesManager => $returns,
            Role::Warehouse => $returns->where('warehouse_id', $actor->warehouse_id),
            default => $returns->whereRaw('1 = 0'),
        };
    }

    /**
     * A shipped order of the actor's warehouse, by id or number. Warehouse staff don't see
     * orders otherwise, so any other order looks missing.
     *
     * @return Builder<Order>
     */
    public function returnableOrders(User $actor): Builder
    {
        Gate::forUser($actor)->authorize('record', OrderReturn::class);

        return Order::query()->where('warehouse_id', $actor->warehouse_id)->whereIn('status', self::RETURNABLE);
    }

    /**
     * The order a return is recorded against. Scope first: warehouse staff reach only their
     * warehouse's shipped orders, everyone else the orders they can see; then the permission.
     */
    public function orderFor(User $actor, int $orderId): Order
    {
        $orders = $actor->role === Role::Warehouse
            ? Order::query()->where('warehouse_id', $actor->warehouse_id)->whereIn('status', self::RETURNABLE)
            : $this->orders->visible($actor);
        $order = $orders->findOrFail($orderId);
        Gate::forUser($actor)->authorize('record', OrderReturn::class);

        return $order;
    }

    /** @return array<int, int> productId => qty pending or approved for return, across the order's returns */
    public function returned(int $orderId, bool $pending): array
    {
        /** @var array<int, int> */
        return DB::table('order_return_lines')
            ->join('order_returns', 'order_returns.id', '=', 'order_return_lines.order_return_id')
            ->where('order_returns.order_id', $orderId)
            ->where('order_returns.status', ($pending ? ReturnStatus::Pending : ReturnStatus::Approved)->value)
            ->groupBy('order_return_lines.product_id')
            ->selectRaw('order_return_lines.product_id, SUM(order_return_lines.qty) AS qty')
            ->pluck('qty', 'product_id')
            ->map(fn (mixed $qty): int => is_numeric($qty) ? (int) $qty : 0)
            ->all();
    }

    /** Locks the return, last in the lock order. Only a pending one can be decided. */
    public function lockPending(int $returnId, ReturnStatus $to): OrderReturn
    {
        $return = OrderReturn::query()->lockForUpdate()->findOrFail($returnId);

        if ($return->status !== ReturnStatus::Pending) {
            throw new InvalidTransition("A return that is {$return->status->value} can't be {$to->value}.", ['status' => $return->status->value]);
        }

        return $return;
    }

    /** @return array<int, int> productId => qty, read before any lock */
    public function lines(OrderReturn $return): array
    {
        /** @var array<int, int> */
        return $return->lines()->orderBy('product_id')->pluck('qty', 'product_id')->map(fn (mixed $qty): int => is_numeric($qty) ? (int) $qty : 0)->all();
    }
}
