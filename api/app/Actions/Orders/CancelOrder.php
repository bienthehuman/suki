<?php

declare(strict_types=1);

namespace App\Actions\Orders;

use App\Actions\Stock\ReleaseStock;
use App\Actions\Stock\StockAccess;
use App\Auth\Permission;
use App\Domain\Orders\OrderStatus;
use App\Domain\Orders\PickListStatus;
use App\Models\Order;
use App\Models\PickList;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/** Any time before it ships. Once picking starts, only a manager or admin may. */
final class CancelOrder
{
    public function __construct(
        private readonly OrderAccess $access,
        private readonly OrderLines $orderLines,
        private readonly StockAccess $rules,
        private readonly LockOrder $lock,
        private readonly MoveOrder $move,
        private readonly ReleaseStock $release,
    ) {}

    public function handle(int $orderId, string $reason, User $actor): Order
    {
        $any = $actor->hasPermission(Permission::OrdersCancelAny);
        $seen = $this->access->find($actor, $orderId, $any ? Permission::OrdersCancelAny : Permission::OrdersCancelOwn);
        $reason = $this->rules->reason($reason);
        $lines = $this->orderLines->of($seen);

        return DB::transaction(function () use ($seen, $lines, $any, $reason, $actor): Order {
            $order = $this->lock->handle($seen, $lines);

            if (! $any && in_array($order->status, [OrderStatus::Picking, OrderStatus::Packed], true)) {
                throw new AuthorizationException;
            }

            $listId = PickList::query()->where('order_id', $order->id)->value('id');
            $reserved = in_array($order->status, OrderStatus::reserving(), true);
            $this->move->handle($order, OrderStatus::Cancelled, 'CancelOrder', $actor, ['cancelled_by' => $actor->id, 'cancelled_at' => now(), 'cancellation_reason' => $reason], ['reason' => $reason]);

            if ($reserved) {
                $this->release->handle($order->warehouse_id, $lines);
            }

            PickList::query()->whereKey($listId)->update(['status' => PickListStatus::Voided, 'voided_at' => now()]);

            return $order;
        }, attempts: 3);
    }
}
