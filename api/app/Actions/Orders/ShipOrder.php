<?php

declare(strict_types=1);

namespace App\Actions\Orders;

use App\Actions\Stock\PostStockMovement;
use App\Domain\Orders\OrderStatus;
use App\Domain\Stock\MovementType;
use App\Models\PickList;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** The goods leave: a shipment movement per line takes them off on_hand and off the reservation together. */
final class ShipOrder
{
    public function __construct(
        private readonly OrderAccess $access,
        private readonly OrderLines $orderLines,
        private readonly LockOrder $lock,
        private readonly MoveOrder $move,
        private readonly PostStockMovement $post,
    ) {}

    public function handle(int $orderId, User $actor): PickList
    {
        $seen = $this->access->findForWarehouse($actor, $orderId);
        $lines = $this->orderLines->of($seen);

        return DB::transaction(function () use ($seen, $lines, $actor): PickList {
            $order = $this->lock->handle($seen, $lines);
            $list = PickList::query()->where('order_id', $order->id)->sole();
            $this->move->handle($order, OrderStatus::Shipped, 'ShipOrder', $actor, ['shipped_at' => now()]);

            foreach ($lines as $productId => $qty) {
                $this->post->handle($productId, $order->warehouse_id, -$qty, MovementType::Shipment, $actor, reference: ['order', $order->id]);
            }

            return $list;
        }, attempts: 3);
    }
}
