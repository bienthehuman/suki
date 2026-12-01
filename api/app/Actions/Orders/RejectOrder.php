<?php

declare(strict_types=1);

namespace App\Actions\Orders;

use App\Actions\Stock\ReleaseStock;
use App\Actions\Stock\StockAccess;
use App\Auth\Permission;
use App\Domain\Orders\OrderStatus;
use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class RejectOrder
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
        $seen = $this->access->find($actor, $orderId, Permission::OrdersApprove);
        $reason = $this->rules->reason($reason);
        $lines = $this->orderLines->of($seen);

        return DB::transaction(function () use ($seen, $lines, $reason, $actor): Order {
            $order = $this->lock->handle($seen, $lines);
            $this->move->handle($order, OrderStatus::Rejected, 'RejectOrder', $actor, ['rejected_by' => $actor->id, 'rejection_reason' => $reason], ['reason' => $reason]);
            $this->release->handle($order->warehouse_id, $lines);

            return $order;
        }, attempts: 3);
    }
}
