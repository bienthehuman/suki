<?php

declare(strict_types=1);

namespace App\Support\Stock;

use Illuminate\Support\Facades\DB;

/**
 * Stock with less available (on hand minus reserved) than its product's reorder point:
 * the stock list's `below_reorder` filter, and the daily digest.
 */
final class LowStock
{
    /** The rule, on `stock_levels` joined to `products`. */
    public const string BELOW_REORDER = 'stock_levels.on_hand - stock_levels.reserved < products.reorder_point';

    /**
     * What's low in each active warehouse, for products still for sale, shortest first.
     * Warehouses with nothing low are left out.
     *
     * @return list<array{id: int, code: string, name: string, rows: list<array{sku: string, name: string, unit: string, available: int, reorder_point: int}>}>
     */
    public function byWarehouse(): array
    {
        $rows = DB::table('stock_levels')
            ->join('products', 'products.id', '=', 'stock_levels.product_id')
            ->join('warehouses', 'warehouses.id', '=', 'stock_levels.warehouse_id')
            ->where('products.is_active', true)
            ->where('warehouses.is_active', true)
            ->whereRaw(self::BELOW_REORDER)
            ->select(['warehouses.id as warehouse_id', 'warehouses.code', 'warehouses.name as warehouse_name', 'products.sku', 'products.name', 'products.unit', 'products.reorder_point'])
            ->selectRaw('stock_levels.on_hand - stock_levels.reserved as available')
            ->orderBy('warehouses.code')
            ->orderByRaw('products.reorder_point - (stock_levels.on_hand - stock_levels.reserved) desc')
            ->orderBy('products.sku')
            ->get();

        $warehouses = [];

        foreach ($rows as $row) {
            $id = (int) $row->warehouse_id;
            $warehouses[$id] ??= ['id' => $id, 'code' => (string) $row->code, 'name' => (string) $row->warehouse_name, 'rows' => []];
            $warehouses[$id]['rows'][] = [
                'sku' => (string) $row->sku,
                'name' => (string) $row->name,
                'unit' => (string) $row->unit,
                'available' => (int) $row->available,
                'reorder_point' => (int) $row->reorder_point,
            ];
        }

        return array_values($warehouses);
    }
}
