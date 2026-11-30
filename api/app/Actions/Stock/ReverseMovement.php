<?php

declare(strict_types=1);

namespace App\Actions\Stock;

use App\Auth\Permission;
use App\Domain\Stock\AlreadyReversed;
use App\Domain\Stock\MovementType;
use App\Models\StockMovement;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Posts the opposite of a movement. The primary key of stock_reversals, not a
 * check here, is what makes a second reversal impossible.
 */
final class ReverseMovement
{
    public function __construct(private readonly StockAccess $access, private readonly LockStockLevels $lock, private readonly PostStockMovement $post, private readonly AuditLogger $audit) {}

    public function handle(int $movementId, string $reason, User $actor): StockMovement
    {
        $original = StockMovement::query()->findOrFail($movementId);
        $this->access->check($actor, Permission::StockAdjust, $original->warehouse_id);
        $reason = $this->access->reason($reason);

        // Shipments and returns belong to an order; its own flow corrects them.
        if (in_array($original->type, [MovementType::Shipment, MovementType::Return], true)) {
            throw ValidationException::withMessages(['movement' => 'Only receipts, adjustments and counts can be reversed.']);
        }

        return DB::transaction(function () use ($original, $reason, $actor): StockMovement {
            // Lock before testing, so a repeat is "already reversed" and not "insufficient stock".
            $this->lock->handle($original->warehouse_id, [$original->product_id]);

            if (DB::table('stock_reversals')->where('movement_id', $original->id)->exists()) {
                throw new AlreadyReversed;
            }

            $reversal = $this->post->handle($original->product_id, $original->warehouse_id, -$original->qty, MovementType::Adjustment, $actor, $reason, reverses: $original->id);

            try {
                DB::table('stock_reversals')->insert(['movement_id' => $original->id, 'reversal_id' => $reversal->id]);
            } catch (UniqueConstraintViolationException) {
                throw new AlreadyReversed;
            }

            $this->audit->record('stock.reversed', $original, $actor, after: ['reversal_id' => $reversal->id, 'reason' => $reason]);

            return $reversal;
        }, attempts: 3);
    }
}
