<?php

declare(strict_types=1);

namespace App\Actions\Stock;

use App\Domain\Stock\InsufficientStock;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Holds stock for an order (ADR 0003). Internal: the calling action owns the
 * transaction, checks permissions, writes the audit row and moves the order to a
 * reserving status, so a reservation is never left without its order.
 *
 * Reserve before the transaction's first plain read: that read fixes the snapshot
 * MariaDB 11.6+ checks writes against, and every order that commits in between
 * then costs this one a retry.
 */
final class ReserveStock
{
    public function __construct(private readonly LockStockLevels $lock) {}

    /** @param array<int, int> $lines productId => qty */
    public function handle(int $warehouseId, array $lines): void
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('ReserveStock runs inside the transaction of the action that calls it.');
        }

        ksort($lines); // one lock order for every transaction, so none deadlock
        $short = [];

        foreach ($lines as $productId => $qty) {
            if ($qty <= 0) {
                throw new LogicException("Cannot reserve {$qty} of product {$productId}.");
            }

            // A refused update may have seen an older value, and reports no numbers.
            // Lock the row, which stays locked, and look again before saying no.
            if (! $this->reserve($warehouseId, $productId, $qty)) {
                $level = $this->lock->handle($warehouseId, [$productId])[$productId];

                if (! $this->reserve($warehouseId, $productId, $qty)) {
                    $short[] = ['product_id' => $productId, 'requested' => $qty, 'available' => $level['on_hand'] - $level['reserved']];
                }
            }
        }

        if ($short !== []) {
            $this->fail($short);
        }
    }

    /** @phpstan-impure the row can change between two calls */
    private function reserve(int $warehouseId, int $productId, int $qty): bool
    {
        // Check and change in one statement: nothing can happen between them.
        return DB::table('stock_levels')->where('product_id', $productId)->where('warehouse_id', $warehouseId)
            ->whereRaw('on_hand - reserved >= ?', [$qty])
            ->increment('reserved', $qty) === 1;
    }

    /** @param list<array{product_id: int, requested: int, available: int}> $short */
    private function fail(array $short): never
    {
        /** @var array<int, string> $skus */
        $skus = DB::table('products')->whereIn('id', array_column($short, 'product_id'))->pluck('sku', 'id')->all();
        $lines = array_map(fn (array $line): array => [...$line, 'sku' => $skus[$line['product_id']] ?? ''], $short);

        throw new InsufficientStock(count($lines) === 1 ? "1 line can't be reserved." : count($lines)." lines can't be reserved.", ['lines' => $lines]);
    }
}
