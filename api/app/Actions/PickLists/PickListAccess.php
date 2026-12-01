<?php

declare(strict_types=1);

namespace App\Actions\PickLists;

use App\Actions\Orders\LockOrder;
use App\Auth\Role;
use App\Domain\Orders\InvalidTransition;
use App\Domain\Orders\OrderStatus;
use App\Models\Order;
use App\Models\PickList;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;

/** Who may touch which pick list (docs/RBAC.md). Scope first: a list outside it looks missing. */
final class PickListAccess
{
    public function __construct(private readonly LockOrder $lock) {}

    /** @param string $ability a method of PickListPolicy */
    public function find(User $actor, int $listId, string $ability): PickList
    {
        $list = $this->visible($actor)->findOrFail($listId);

        Gate::forUser($actor)->authorize($ability, $list);

        return $list;
    }

    /** @return Builder<PickList> */
    public function visible(User $actor): Builder
    {
        return match ($actor->role) {
            Role::Admin, Role::SalesManager => PickList::query(),
            Role::Warehouse => PickList::query()->where('warehouse_id', $actor->warehouse_id),
            Role::SalesRep, Role::Customer => PickList::query()->whereRaw('1 = 0'),
        };
    }

    /**
     * Locks the order and then reads its list again. Everything that writes a list
     * holds its order's row, so the list can't change after this.
     *
     * @param  list<OrderStatus>  $allowed
     * @return array{Order, PickList}
     */
    public function lock(PickList $seen, array $allowed): array
    {
        $order = $this->lock->handle(Order::query()->make()->forceFill(['id' => $seen->order_id, 'warehouse_id' => $seen->warehouse_id]));

        if (! in_array($order->status, $allowed, true)) {
            throw new InvalidTransition("The order is {$order->status->value}, so its pick list can't change.", ['status' => $order->status->value]);
        }

        return [$order, PickList::query()->lockForUpdate()->findOrFail($seen->id)];
    }
}
