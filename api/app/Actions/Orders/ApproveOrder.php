<?php

declare(strict_types=1);

namespace App\Actions\Orders;

use App\Auth\Permission;
use App\Domain\Orders\OrderStatus;
use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** The manager's decision is the credit override, so credit isn't checked again (D3). */
final class ApproveOrder
{
    public function __construct(
        private readonly OrderAccess $access,
        private readonly LockOrder $lock,
        private readonly MoveOrder $move,
        private readonly CreatePickList $pickList,
    ) {}

    public function handle(int $orderId, User $actor): Order
    {
        $seen = $this->access->find($actor, $orderId, Permission::OrdersApprove);

        return DB::transaction(function () use ($seen, $actor): Order {
            $order = $this->lock->handle($seen);
            $toPick = $order->lines()->orderBy('id')->get();
            $this->move->handle($order, OrderStatus::Approved, 'ApproveOrder', $actor, ['approved_by' => $actor->id, 'approved_at' => now()]);
            $this->pickList->handle($order, $toPick);

            return $order;
        }, attempts: 3);
    }
}
