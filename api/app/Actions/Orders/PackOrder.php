<?php

declare(strict_types=1);

namespace App\Actions\Orders;

use App\Domain\Orders\OrderStatus;
use App\Domain\Orders\PickListStatus;
use App\Models\PickList;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class PackOrder
{
    public function __construct(private readonly OrderAccess $access, private readonly LockOrder $lock, private readonly MoveOrder $move) {}

    public function handle(int $orderId, User $actor): PickList
    {
        $seen = $this->access->findForWarehouse($actor, $orderId);

        return DB::transaction(function () use ($seen, $actor): PickList {
            $order = $this->lock->handle($seen);
            $this->move->check($order, OrderStatus::Packed, 'PackOrder');
            $list = PickList::query()->where('order_id', $order->id)->sole();

            if ($list->lines()->whereColumn('qty_picked', '<', 'qty_to_pick')->exists()) {
                throw ValidationException::withMessages(['lines' => 'Every line must be fully picked first.']);
            }

            $this->move->handle($order, OrderStatus::Packed, 'PackOrder', $actor);
            $list->update(['status' => PickListStatus::Picked]);

            return $list;
        }, attempts: 3);
    }
}
