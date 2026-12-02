<?php

declare(strict_types=1);

namespace App\Actions\Transfers;

use App\Actions\Stock\LockStockLevels;
use App\Actions\Stock\PostStockMovement;
use App\Domain\Stock\InsufficientStock;
use App\Domain\Stock\MovementType;
use App\Domain\Transfers\TransferStatus;
use App\Models\StockTransfer;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;

/**
 * The goods leave the source: a transfer_out movement per line. Orders' reservations
 * come first, so shipping can lose to an order for the last units (D22): 409,
 * listing every short line. Locks the stock rows, then the transfer (docs/LIFECYCLE.md).
 */
final class ShipTransfer
{
    public function __construct(
        private readonly TransferAccess $access,
        private readonly LockStockLevels $lock,
        private readonly PostStockMovement $post,
        private readonly AuditLogger $audit,
    ) {}

    public function handle(int $transferId, User $actor): StockTransfer
    {
        $seen = $this->access->find($actor, $transferId, 'ship');
        $lines = $this->access->lines($seen); // lines never change, so reading them first is safe

        return DB::transaction(function () use ($seen, $lines, $actor): StockTransfer {
            $levels = $this->lock->handle($seen->from_warehouse_id, array_keys($lines));
            $transfer = $this->access->lockFor($seen->id, TransferStatus::InTransit, 'ShipTransfer');

            $short = [];
            foreach ($lines as $productId => $qty) {
                $available = $levels[$productId]['on_hand'] - $levels[$productId]['reserved'];
                if ($available < $qty) {
                    $short[] = ['product_id' => $productId, 'requested' => $qty, 'available' => $available];
                }
            }
            if ($short !== []) {
                $this->fail($short);
            }

            foreach ($lines as $productId => $qty) {
                $this->post->handle($productId, $transfer->from_warehouse_id, -$qty, MovementType::TransferOut, $actor, reference: ['stock_transfer', $transfer->id]);
            }
            $transfer->forceFill(['status' => TransferStatus::InTransit, 'shipped_by' => $actor->id, 'shipped_at' => now()])->save();
            $this->audit->record('transfer.shipped', $transfer, $actor, ['status' => TransferStatus::Open->value], ['status' => $transfer->status->value]);

            return $transfer;
        }, attempts: 3);
    }

    /** @param list<array{product_id: int, requested: int, available: int}> $short */
    private function fail(array $short): never
    {
        /** @var array<int, string> $skus */
        $skus = DB::table('products')->whereIn('id', array_column($short, 'product_id'))->pluck('sku', 'id')->all();
        $lines = array_map(fn (array $line): array => [...$line, 'sku' => $skus[$line['product_id']] ?? ''], $short);

        throw new InsufficientStock(count($lines) === 1 ? "1 line can't be shipped." : count($lines)." lines can't be shipped.", ['lines' => $lines]);
    }
}
