<?php

declare(strict_types=1);

namespace App\Actions\Orders;

use App\Actions\Credit\CustomerTransaction;
use App\Models\Order;
use App\Models\User;
use App\Models\Warehouse;
use App\Support\Audit\AuditLogger;
use Illuminate\Validation\ValidationException;

/**
 * Moves a draft to another warehouse (D20). Nothing is reserved yet, so only the
 * draft changes; submitting reserves in the new one. Takes the customer lock like
 * every draft write, so it can't overlap a submit.
 */
final class ChangeDraftWarehouse
{
    public function __construct(private readonly OrderAccess $access, private readonly CustomerTransaction $transaction, private readonly AuditLogger $audit) {}

    /** @param int $version the version the caller last saw */
    public function handle(int $orderId, int $version, int $warehouseId, User $actor): Order
    {
        $customerId = $this->access->find($actor, $orderId, 'changeWarehouse')->customer_id;
        $warehouse = Warehouse::query()->whereKey($warehouseId)->where('is_active', true)->first()
            ?? throw ValidationException::withMessages(['warehouse_id' => 'Choose an active warehouse.']);

        return $this->transaction->run($customerId, function () use ($orderId, $version, $warehouse, $actor): Order {
            $order = Order::query()->lockForUpdate()->findOrFail($orderId);
            ReplaceDraftLines::assertDraft($order, $version);

            if ($order->warehouse_id === $warehouse->id) {
                return $order; // already there: nothing to change
            }

            $before = $order->warehouse_id;
            $order->warehouse_id = $warehouse->id;
            $order->version++;
            $order->save();
            $this->audit->record('order.warehouse_changed', $order, $actor, ['warehouse_id' => $before], ['warehouse_id' => $warehouse->id, 'version' => $order->version]);

            return $order->refresh();
        });
    }
}
