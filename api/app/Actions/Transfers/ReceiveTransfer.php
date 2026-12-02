<?php

declare(strict_types=1);

namespace App\Actions\Transfers;

use App\Actions\Stock\LockStockLevels;
use App\Actions\Stock\PostStockMovement;
use App\Actions\Stock\StockAccess;
use App\Domain\Stock\MovementType;
use App\Domain\Transfers\TransferStatus;
use App\Models\StockTransfer;
use App\Models\StockTransferLine;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The goods arrive: a transfer_in movement for what came. Less than was shipped needs
 * a reason, and the difference is recorded as lost; more is refused (D24).
 */
final class ReceiveTransfer
{
    public function __construct(
        private readonly TransferAccess $access,
        private readonly StockAccess $stock,
        private readonly LockStockLevels $lock,
        private readonly PostStockMovement $post,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  array<int, int>  $received  productId => qty that arrived, for every line
     * @param  array<int, string>  $reasons  productId => why some went missing, for each short line
     */
    public function handle(int $transferId, array $received, array $reasons, User $actor): StockTransfer
    {
        $seen = $this->access->find($actor, $transferId, 'receive');
        $shipped = $this->access->lines($seen);
        $lost = $this->check($shipped, $received, $reasons);
        /** @var array<int, int> $lineIds productId => line id */
        $lineIds = $seen->lines()->pluck('id', 'product_id')->map(fn (mixed $id): int => is_numeric($id) ? (int) $id : 0)->all();

        return DB::transaction(function () use ($seen, $shipped, $received, $lost, $lineIds, $actor): StockTransfer {
            $this->lock->handle($seen->to_warehouse_id, array_keys($shipped));
            $transfer = $this->access->lockFor($seen->id, TransferStatus::Received, 'ReceiveTransfer');

            foreach ($shipped as $productId => $qty) {
                if ($received[$productId] > 0) {
                    $this->post->handle($productId, $transfer->to_warehouse_id, $received[$productId], MovementType::TransferIn, $actor, reference: ['stock_transfer', $transfer->id]);
                }
                StockTransferLine::query()->whereKey($lineIds[$productId])->update(['qty_received' => $received[$productId], 'lost_reason' => $lost[$productId] ?? null]);
            }
            $transfer->forceFill(['status' => TransferStatus::Received, 'received_by' => $actor->id, 'received_at' => now()])->save();
            $this->audit->record('transfer.received', $transfer, $actor, ['status' => TransferStatus::InTransit->value], ['status' => $transfer->status->value, 'received' => $received, 'lost' => $lost]);

            return $transfer;
        }, attempts: 3);
    }

    /**
     * @param  array<int, int>  $shipped
     * @param  array<int, int>  $received
     * @param  array<int, string>  $reasons
     * @return array<int, string> productId => reason, for each short line
     */
    private function check(array $shipped, array $received, array $reasons): array
    {
        if (array_diff_key($shipped, $received) !== [] || array_diff_key($received, $shipped) !== []) {
            throw ValidationException::withMessages(['lines' => 'Give the quantity received for every line of the transfer, and no others.']);
        }

        $lost = [];
        foreach ($shipped as $productId => $qty) {
            if ($received[$productId] < 0) {
                throw ValidationException::withMessages(['lines' => "Product {$productId}: the quantity received can't be negative."]);
            }
            if ($received[$productId] > $qty) {
                throw ValidationException::withMessages(['lines' => "Product {$productId}: {$received[$productId]} received, but only {$qty} were shipped."]);
            }
            if ($received[$productId] < $qty) {
                $lost[$productId] = $this->stock->reason($reasons[$productId] ?? '');
            }
        }

        return $lost;
    }
}
