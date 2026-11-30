<?php

declare(strict_types=1);

namespace App\Actions\Stock;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Locks stock rows in the system-wide order (product id ascending) and returns
 * their current quantities. A locking read sees the latest committed values on
 * every database; a plain read inside a MySQL transaction may not.
 */
final class LockStockLevels
{
    /**
     * @param  list<int>  $productIds
     * @return array<int, array{on_hand: int, reserved: int}>
     */
    public function handle(int $warehouseId, array $productIds): array
    {
        sort($productIds);
        $levels = [];

        foreach ($productIds as $id) {
            /** @var object{on_hand: int|string, reserved: int|string}|null $row */
            $row = DB::table('stock_levels')->where('product_id', $id)->where('warehouse_id', $warehouseId)->lockForUpdate()->first();

            if ($row === null) {
                throw ValidationException::withMessages(['lines' => "Product {$id} is not stocked in this warehouse."]);
            }

            $levels[$id] = ['on_hand' => (int) $row->on_hand, 'reserved' => (int) $row->reserved];
        }

        return $levels;
    }
}
