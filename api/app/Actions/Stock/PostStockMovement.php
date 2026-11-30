<?php

declare(strict_types=1);

namespace App\Actions\Stock;

use App\Domain\Stock\InsufficientStock;
use App\Domain\Stock\MovementType;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The only writer of stock_movements and of stock_levels.on_hand. Internal: the
 * calling action checks permissions and writes the audit row. Callers posting
 * several products lock them all first (LockStockLevels) or post in id order.
 */
final class PostStockMovement
{
    public const int MAX_ON_HAND = 2_147_483_647;

    public function __construct(private readonly LockStockLevels $lock) {}

    /** @param array{string, int}|null $reference type and id of what caused the movement */
    public function handle(int $productId, int $warehouseId, int $qty, MovementType $type, User $actor, ?string $reason = null, ?array $reference = null, ?int $reverses = null): StockMovement
    {
        return DB::transaction(function () use ($productId, $warehouseId, $qty, $type, $actor, $reason, $reference, $reverses): StockMovement {
            $level = $this->lock->handle($warehouseId, [$productId])[$productId];
            // Shipping consumes the order's reservation along with the stock.
            $reserved = $level['reserved'] + ($type === MovementType::Shipment ? $qty : 0);
            $onHand = $level['on_hand'] + $qty;

            if ($onHand > self::MAX_ON_HAND) {
                throw ValidationException::withMessages(['lines' => "Product {$productId} would exceed the largest stock quantity."]);
            }

            if ($reserved < 0 || $onHand < $reserved) {
                throw new InsufficientStock(errors: ['lines' => [[
                    'product_id' => $productId,
                    'requested' => -$qty,
                    'available' => $type === MovementType::Shipment ? $level['reserved'] : $level['on_hand'] - $level['reserved'],
                ]]]);
            }

            $movement = new StockMovement([
                'product_id' => $productId,
                'warehouse_id' => $warehouseId,
                'qty' => $qty,
                'type' => $type,
                'reason' => $reason,
                'reference_type' => $reference[0] ?? null,
                'reference_id' => $reference[1] ?? null,
                'reverses_movement_id' => $reverses,
                'created_by' => $actor->id,
                'created_at' => now(),
            ]);
            $movement->save();

            DB::table('stock_levels')->where('product_id', $productId)->where('warehouse_id', $warehouseId)
                ->update(['on_hand' => $onHand, 'reserved' => $reserved]);

            return $movement;
        }, attempts: 3);
    }
}
