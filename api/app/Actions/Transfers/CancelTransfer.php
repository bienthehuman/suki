<?php

declare(strict_types=1);

namespace App\Actions\Transfers;

use App\Actions\Stock\StockAccess;
use App\Domain\Transfers\TransferStatus;
use App\Models\StockTransfer;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;

/** Before shipping only: nothing has moved, so nothing needs undoing. A shipped transfer is received, then sent back (D23). */
final class CancelTransfer
{
    public function __construct(private readonly TransferAccess $access, private readonly StockAccess $stock, private readonly AuditLogger $audit) {}

    public function handle(int $transferId, string $reason, User $actor): StockTransfer
    {
        $this->access->find($actor, $transferId, 'manage');
        $reason = $this->stock->reason($reason);

        return DB::transaction(function () use ($transferId, $reason, $actor): StockTransfer {
            $transfer = $this->access->lockFor($transferId, TransferStatus::Cancelled, 'CancelTransfer');
            $transfer->forceFill(['status' => TransferStatus::Cancelled, 'reason' => $reason, 'cancelled_by' => $actor->id, 'cancelled_at' => now()])->save();
            $this->audit->record('transfer.cancelled', $transfer, $actor, ['status' => TransferStatus::Open->value], ['status' => $transfer->status->value, 'reason' => $reason]);

            return $transfer;
        }, attempts: 3);
    }
}
