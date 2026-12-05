<?php

declare(strict_types=1);

namespace App\Support\Stock;

use App\Domain\Transfers\TransferStatus;
use Illuminate\Support\Facades\DB;

/**
 * Stock with less available (on hand minus reserved) than its product's reorder point:
 * the stock list's `below_reorder` filter, the daily digest and the low-stock report.
 */
final class LowStock
{
    /** The rule, on `stock_levels` joined to `products`. */
    public const string BELOW_REORDER = 'stock_levels.on_hand - stock_levels.reserved < products.reorder_point';

    /**
     * What's low in active warehouses, for products still for sale: by warehouse code, then
     * the shortest first, then SKU. `short` is how far below the reorder point; `incoming` is
     * what transfers in transit are bringing to that warehouse.
     *
     * @return list<array{product_id: int, warehouse_id: int, warehouse_code: string, warehouse_name: string, sku: string, name: string, unit: string, on_hand: int, reserved: int, available: int, reorder_point: int, short: int, incoming: int}>
     */
    public function rows(?int $warehouseId = null): array
    {
        $levels = DB::table('stock_levels')
            ->join('products', 'products.id', '=', 'stock_levels.product_id')
            ->join('warehouses', 'warehouses.id', '=', 'stock_levels.warehouse_id')
            ->where('products.is_active', true)
            ->where('warehouses.is_active', true)
            ->whereRaw(self::BELOW_REORDER)
            ->when($warehouseId !== null, fn ($q) => $q->where('stock_levels.warehouse_id', $warehouseId))
            ->select(['stock_levels.product_id', 'stock_levels.warehouse_id', 'warehouses.code', 'warehouses.name as warehouse_name', 'products.sku', 'products.name', 'products.unit', 'products.reorder_point', 'stock_levels.on_hand', 'stock_levels.reserved'])
            ->orderBy('warehouses.code')
            ->orderByRaw('products.reorder_point - (stock_levels.on_hand - stock_levels.reserved) desc')
            ->orderBy('products.sku')
            ->get();

        $incoming = $this->incoming($warehouseId);

        return array_values(array_map(function (object $r) use ($incoming): array {
            $available = (int) $r->on_hand - (int) $r->reserved;

            return [
                'product_id' => (int) $r->product_id,
                'warehouse_id' => (int) $r->warehouse_id,
                'warehouse_code' => (string) $r->code,
                'warehouse_name' => (string) $r->warehouse_name,
                'sku' => (string) $r->sku,
                'name' => (string) $r->name,
                'unit' => (string) $r->unit,
                'on_hand' => (int) $r->on_hand,
                'reserved' => (int) $r->reserved,
                'available' => $available,
                'reorder_point' => (int) $r->reorder_point,
                'short' => (int) $r->reorder_point - $available,
                'incoming' => $incoming["{$r->warehouse_id}:{$r->product_id}"] ?? 0,
            ];
        }, $levels->all()));
    }

    /**
     * What's low in each active warehouse, grouped for the digest. Warehouses with nothing
     * low are left out.
     *
     * @return list<array{id: int, code: string, name: string, rows: list<array{sku: string, name: string, unit: string, available: int, reorder_point: int}>}>
     */
    public function byWarehouse(): array
    {
        $warehouses = [];

        foreach ($this->rows() as $row) {
            $id = $row['warehouse_id'];
            $warehouses[$id] ??= ['id' => $id, 'code' => $row['warehouse_code'], 'name' => $row['warehouse_name'], 'rows' => []];
            $warehouses[$id]['rows'][] = [
                'sku' => $row['sku'],
                'name' => $row['name'],
                'unit' => $row['unit'],
                'available' => $row['available'],
                'reorder_point' => $row['reorder_point'],
            ];
        }

        return array_values($warehouses);
    }

    /**
     * Units on transfers in transit, by "warehouse:product" of where they're going.
     *
     * @return array<string, int>
     */
    private function incoming(?int $warehouseId): array
    {
        $sums = DB::table('stock_transfer_lines')
            ->join('stock_transfers', 'stock_transfers.id', '=', 'stock_transfer_lines.stock_transfer_id')
            ->where('stock_transfers.status', TransferStatus::InTransit->value)
            ->when($warehouseId !== null, fn ($q) => $q->where('stock_transfers.to_warehouse_id', $warehouseId))
            ->groupBy('stock_transfers.to_warehouse_id', 'stock_transfer_lines.product_id')
            ->select(['stock_transfers.to_warehouse_id', 'stock_transfer_lines.product_id'])
            ->selectRaw('SUM(stock_transfer_lines.qty) as qty')
            ->get();

        $incoming = [];
        foreach ($sums as $s) {
            $incoming["{$s->to_warehouse_id}:{$s->product_id}"] = (int) $s->qty;
        }

        return $incoming;
    }
}
