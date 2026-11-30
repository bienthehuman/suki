<?php

declare(strict_types=1);

namespace App\Support\Stock;

use App\Domain\Orders\OrderStatus;
use Illuminate\Support\Facades\DB;

/**
 * Finds stock that breaks an invariant (docs/DATA_MODEL.md). A first pass compares
 * everything without locking; each suspect is then re-checked while holding its
 * stock row, which every writer takes, so work in progress is never reported.
 */
final class StockReconciler
{
    /** @return list<array{product_id: int, warehouse_id: int, problem: string, stored: int, expected: int}> */
    public function drift(): array
    {
        $drift = [];

        foreach ($this->suspects() as [$product, $warehouse]) {
            array_push($drift, ...DB::transaction(fn (): array => $this->recheck($product, $warehouse), attempts: 3));
        }

        return $drift;
    }

    /** @return list<array{int, int}> */
    private function suspects(): array
    {
        $levels = [];
        foreach (DB::table('stock_levels')->get() as $row) {
            $levels[$this->key($row)] = [$this->int($row, 'on_hand'), $this->int($row, 'reserved')];
        }

        $moved = [];
        foreach (DB::table('stock_movements')->selectRaw('product_id, warehouse_id, SUM(qty) AS total')->groupBy('product_id', 'warehouse_id')->get() as $row) {
            $moved[$this->key($row)] = $this->int($row, 'total');
        }

        $held = [];
        foreach (DB::table('order_lines')->join('orders', 'orders.id', '=', 'order_lines.order_id')->whereIn('orders.status', OrderStatus::reserving())
            ->selectRaw('order_lines.product_id, orders.warehouse_id, SUM(order_lines.qty) AS total')->groupBy('order_lines.product_id', 'orders.warehouse_id')->get() as $row) {
            $held[$this->key($row)] = $this->int($row, 'total');
        }

        $pairs = [];
        foreach (DB::table('products')->crossJoin('warehouses')->select(['products.id as product_id', 'warehouses.id as warehouse_id'])->get() as $row) {
            $pairs[$this->key($row)] = true;
        }

        $suspects = [];
        foreach (array_keys($pairs + $levels + $moved + $held) as $key) {
            if (($levels[$key] ?? null) !== [$moved[$key] ?? 0, $held[$key] ?? 0]) {
                [$product, $warehouse] = explode(':', $key);
                $suspects[] = [(int) $product, (int) $warehouse];
            }
        }

        return $suspects;
    }

    /** @return list<array{product_id: int, warehouse_id: int, problem: string, stored: int, expected: int}> */
    private function recheck(int $product, int $warehouse): array
    {
        $row = DB::table('stock_levels')->where('product_id', $product)->where('warehouse_id', $warehouse)->lockForUpdate()->first();
        $at = ['product_id' => $product, 'warehouse_id' => $warehouse];
        $moved = (int) DB::table('stock_movements')->where($at)->sum('qty');
        $held = (int) DB::table('order_lines')->join('orders', 'orders.id', '=', 'order_lines.order_id')->where('order_lines.product_id', $product)
            ->where('orders.warehouse_id', $warehouse)->whereIn('orders.status', OrderStatus::reserving())->sum('order_lines.qty');

        if ($row === null) {
            return [[...$at, 'problem' => 'missing stock level', 'stored' => 0, 'expected' => $moved]];
        }

        $drift = [];
        foreach (['on_hand' => $moved, 'reserved' => $held] as $column => $expected) {
            if (($stored = $this->int($row, $column)) !== $expected) {
                $drift[] = [...$at, 'problem' => $column, 'stored' => $stored, 'expected' => $expected];
            }
        }

        return $drift;
    }

    private function key(object $row): string
    {
        return $this->int($row, 'product_id').':'.$this->int($row, 'warehouse_id');
    }

    private function int(object $row, string $column): int
    {
        $value = ((array) $row)[$column] ?? 0;

        return is_numeric($value) ? (int) $value : 0;
    }
}
