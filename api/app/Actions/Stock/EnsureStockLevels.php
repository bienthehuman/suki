<?php

declare(strict_types=1);

namespace App\Actions\Stock;

use App\Models\Product;
use App\Models\Warehouse;
use Illuminate\Support\Facades\DB;

/**
 * Gives a new product or warehouse its stock rows. Call inside the transaction
 * that creates it, with lock() first: otherwise a product and a warehouse created
 * at the same moment don't see each other, and their row is never made.
 */
final class EnsureStockLevels
{
    public function lock(): void
    {
        DB::table('number_sequences')->where('name', 'catalog')->where('period', 'lock')->lockForUpdate()->sole();
    }

    public function forProduct(Product $product): void
    {
        $ids = Warehouse::query()->lockForUpdate()->orderBy('id')->pluck('id')->all();
        DB::table('stock_levels')->insert(array_map(fn ($id): array => ['product_id' => $product->id, 'warehouse_id' => $id], $ids));
    }

    public function forWarehouse(Warehouse $warehouse): void
    {
        $ids = Product::query()->lockForUpdate()->orderBy('id')->pluck('id')->all();

        foreach (array_chunk($ids, 500) as $chunk) {
            DB::table('stock_levels')->insert(array_map(fn ($id): array => ['product_id' => $id, 'warehouse_id' => $warehouse->id], $chunk));
        }
    }
}
