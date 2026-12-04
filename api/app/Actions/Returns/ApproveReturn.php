<?php

declare(strict_types=1);

namespace App\Actions\Returns;

use App\Actions\Stock\LockStockLevels;
use App\Actions\Stock\PostStockMovement;
use App\Domain\Returns\ReturnStatus;
use App\Domain\Stock\MovementType;
use App\Models\OrderReturn;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;

/**
 * A sales manager accepts the goods back: a `return` movement per line puts them on the
 * order warehouse's shelves. Money isn't touched: credit notes are accounting, a non-goal (D14).
 */
final class ApproveReturn
{
    public function __construct(
        private readonly ReturnAccess $access,
        private readonly LockStockLevels $lock,
        private readonly PostStockMovement $post,
        private readonly AuditLogger $audit,
    ) {}

    public function handle(int $returnId, User $actor): OrderReturn
    {
        $seen = $this->access->find($actor, $returnId, 'decide');
        $lines = $this->access->lines($seen);

        return DB::transaction(function () use ($seen, $lines, $actor): OrderReturn {
            $this->lock->handle($seen->warehouse_id, array_keys($lines));
            $return = $this->access->lockPending($seen->id, ReturnStatus::Approved);

            foreach ($lines as $productId => $qty) {
                $this->post->handle($productId, $return->warehouse_id, $qty, MovementType::Return, $actor, reference: ['order_return', $return->id]);
            }
            $return->forceFill(['status' => ReturnStatus::Approved, 'decided_by' => $actor->id, 'decided_at' => now()])->save();
            $this->audit->record('return.approved', $return, $actor, ['status' => ReturnStatus::Pending->value], ['status' => $return->status->value]);

            return $return;
        }, attempts: 3);
    }
}
