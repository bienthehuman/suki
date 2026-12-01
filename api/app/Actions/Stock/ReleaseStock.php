<?php

declare(strict_types=1);

namespace App\Actions\Stock;

use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Gives back what ReserveStock held. Internal, like ReserveStock. Stock doesn't
 * record whose reservation it is, so the caller must hold the order's row and have
 * checked its status: releasing twice would free another order's stock.
 */
final class ReleaseStock
{
    /** @param array<int, int> $lines productId => qty */
    public function handle(int $warehouseId, array $lines): void
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('ReleaseStock runs inside the transaction of the action that calls it.');
        }

        ksort($lines);

        foreach ($lines as $productId => $qty) {
            $released = $qty > 0 && DB::table('stock_levels')->where('product_id', $productId)->where('warehouse_id', $warehouseId)
                ->where('reserved', '>=', $qty)->decrement('reserved', $qty) === 1;

            if (! $released) {
                throw new LogicException("Cannot release {$qty} of product {$productId}: that much is not reserved.");
            }
        }
    }
}
