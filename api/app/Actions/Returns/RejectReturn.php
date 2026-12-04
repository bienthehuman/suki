<?php

declare(strict_types=1);

namespace App\Actions\Returns;

use App\Actions\Stock\StockAccess;
use App\Domain\Returns\ReturnStatus;
use App\Models\OrderReturn;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;

/** A sales manager refuses the goods, with a reason. Nothing moves, and the units can be recorded again. */
final class RejectReturn
{
    public function __construct(private readonly ReturnAccess $access, private readonly StockAccess $stock, private readonly AuditLogger $audit) {}

    public function handle(int $returnId, string $reason, User $actor): OrderReturn
    {
        $this->access->find($actor, $returnId, 'decide');
        $reason = $this->stock->reason($reason);

        return DB::transaction(function () use ($returnId, $reason, $actor): OrderReturn {
            $return = $this->access->lockPending($returnId, ReturnStatus::Rejected);
            $return->forceFill(['status' => ReturnStatus::Rejected, 'rejection_reason' => $reason, 'decided_by' => $actor->id, 'decided_at' => now()])->save();
            $this->audit->record('return.rejected', $return, $actor, ['status' => ReturnStatus::Pending->value], ['status' => $return->status->value, 'reason' => $reason]);

            return $return;
        }, attempts: 3);
    }
}
