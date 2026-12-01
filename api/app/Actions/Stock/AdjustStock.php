<?php

declare(strict_types=1);

namespace App\Actions\Stock;

use App\Auth\Permission;
use App\Domain\Stock\MovementType;
use App\Models\StockMovement;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Damage, loss or found stock. Always with a reason. */
final class AdjustStock
{
    public function __construct(private readonly StockAccess $access, private readonly PostStockMovement $post, private readonly AuditLogger $audit) {}

    public function handle(int $warehouseId, int $productId, int $qty, string $reason, User $actor): StockMovement
    {
        $warehouse = $this->access->check($actor, Permission::StockAdjust, $warehouseId);
        $reason = $this->access->reason($reason);

        if ($qty === 0 || abs($qty) > StockAccess::MAX_QTY) {
            throw ValidationException::withMessages(['qty' => 'The quantity must not be zero, and at most '.StockAccess::MAX_QTY.'.']);
        }

        return DB::transaction(function () use ($warehouse, $productId, $qty, $reason, $actor): StockMovement {
            $movement = $this->post->handle($productId, $warehouse->id, $qty, MovementType::Adjustment, $actor, $reason);
            $this->audit->record('stock.adjusted', $movement, $actor, after: ['product_id' => $productId, 'qty' => $qty, 'reason' => $reason]);

            return $movement;
        }, attempts: 3);
    }
}
