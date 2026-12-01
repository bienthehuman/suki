<?php

declare(strict_types=1);

namespace App\Actions\Orders;

use App\Actions\Stock\LockStockLevels;
use App\Domain\Orders\StaleDraft;
use App\Models\Order;

/**
 * Locks what a status change needs, in the system-wide order: stock rows, then the
 * order. Internal: call it first in the transaction, with lines read before it.
 */
final class LockOrder
{
    public function __construct(private readonly LockStockLevels $stock) {}

    /** @param array<int, int> $lines productId => qty, if stock will be released or shipped */
    public function handle(Order $seen, array $lines = []): Order
    {
        $this->stock->handle($seen->warehouse_id, array_keys($lines));
        $order = Order::query()->lockForUpdate()->findOrFail($seen->id);

        // Only a draft's lines can change, and that changes the version.
        if ($lines !== [] && $order->version !== $seen->version) {
            throw new StaleDraft('The order changed at the same moment. Try again.', ['version' => $order->version]);
        }

        return $order;
    }
}
