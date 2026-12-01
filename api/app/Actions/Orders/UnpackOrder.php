<?php

declare(strict_types=1);

namespace App\Actions\Orders;

use App\Domain\Orders\OrderStatus;
use App\Domain\Orders\PickListStatus;
use App\Models\PickList;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Reopens a packed order to fix a pick. */
final class UnpackOrder
{
    public function __construct(private readonly OrderAccess $access, private readonly LockOrder $lock, private readonly MoveOrder $move) {}

    public function handle(int $orderId, User $actor): PickList
    {
        $seen = $this->access->findForWarehouse($actor, $orderId);

        return DB::transaction(function () use ($seen, $actor): PickList {
            $order = $this->lock->handle($seen);
            $list = PickList::query()->where('order_id', $order->id)->sole();
            $this->move->handle($order, OrderStatus::Picking, 'UnpackOrder', $actor);
            $list->update(['status' => PickListStatus::Open]);

            return $list;
        }, attempts: 3);
    }
}
