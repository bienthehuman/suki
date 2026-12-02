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

        foreach ($this->transferSuspects() as $transfer) {
            array_push($drift, ...DB::transaction(fn (): array => $this->transferDrift($transfer, lock: true), attempts: 3));
        }

        return $drift;
    }

    /**
     * Invariant 4: stock is conserved across warehouses. A shipped transfer's lines left
     * the source as transfer_out; a received one's arrived as transfer_in, and what didn't
     * arrive is recorded as lost. Before shipping, nothing moved.
     *
     * @return list<int> transfers to look at again, holding their row
     */
    private function transferSuspects(): array
    {
        $ids = DB::table('stock_transfers')->orderBy('id')->pluck('id')->map(fn (mixed $id): int => is_numeric($id) ? (int) $id : 0)->all();

        return array_values(array_filter($ids, fn (int $id): bool => $this->transferDrift($id, lock: false) !== []));
    }

    /** @return list<array{product_id: int, warehouse_id: int, problem: string, stored: int, expected: int}> */
    private function transferDrift(int $transfer, bool $lock): array
    {
        // Ship and receive lock the transfer row too, so holding it means none is half done.
        $query = DB::table('stock_transfers')->where('id', $transfer);
        $row = $lock ? $query->lockForUpdate()->first() : $query->first();
        if ($row === null) {
            return [];
        }

        $status = ((array) $row)['status'] ?? '';
        $shipped = in_array($status, ['in_transit', 'received'], true);
        $moved = [];
        foreach (DB::table('stock_movements')->where('reference_type', 'stock_transfer')->where('reference_id', $transfer)
            ->selectRaw('product_id, type, SUM(qty) AS total')->groupBy('product_id', 'type')->get() as $m) {
            $moved[$this->int($m, 'product_id')][((array) $m)['type'] ?? ''] = $this->int($m, 'total');
        }

        $drift = [];
        foreach (DB::table('stock_transfer_lines')->where('stock_transfer_id', $transfer)->orderBy('product_id')->get() as $line) {
            $product = $this->int($line, 'product_id');
            $received = ((array) $line)['qty_received'] ?? null;
            $checks = [
                [$this->int($row, 'from_warehouse_id'), 'transfer_out', -($moved[$product]['transfer_out'] ?? 0), $shipped ? $this->int($line, 'qty') : 0],
                [$this->int($row, 'to_warehouse_id'), 'transfer_in', $moved[$product]['transfer_in'] ?? 0, $status === 'received' && is_numeric($received) ? (int) $received : 0],
            ];
            foreach ($checks as [$warehouse, $type, $stored, $expected]) {
                if ($stored !== $expected) {
                    $drift[] = ['product_id' => $product, 'warehouse_id' => $warehouse, 'problem' => "{$type} of transfer ".(string) (((array) $row)['number'] ?? $transfer), 'stored' => $stored, 'expected' => $expected];
                }
            }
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
