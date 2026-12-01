<?php

declare(strict_types=1);

namespace App\Actions\Stock;

use App\Auth\Permission;
use App\Domain\Orders\OrderStatus;
use App\Domain\Stock\CountBelowReserved;
use App\Domain\Stock\MovementType;
use App\Models\StockMovement;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;

/** A cycle count posts differences and never overwrites on_hand. */
final class RecordCount
{
    public function __construct(private readonly StockAccess $access, private readonly LockStockLevels $lock, private readonly PostStockMovement $post, private readonly AuditLogger $audit) {}

    /**
     * @param  array<int, int>  $lines  productId => counted quantity
     * @return list<StockMovement> one per product whose count differs
     */
    public function handle(int $warehouseId, array $lines, User $actor): array
    {
        $warehouse = $this->access->check($actor, Permission::StockCount, $warehouseId);
        $this->access->checkLines($lines, 0);

        return DB::transaction(function () use ($warehouse, $lines, $actor): array {
            $levels = $this->lock->handle($warehouse->id, array_keys($lines));
            $short = [];

            foreach ($lines as $productId => $counted) {
                if ($counted < $levels[$productId]['reserved']) {
                    $short[] = ['product_id' => $productId, 'counted' => $counted, 'reserved' => $levels[$productId]['reserved'], 'orders' => $this->holders($productId, $warehouse->id)];
                }
            }

            if ($short !== []) {
                throw new CountBelowReserved(errors: ['lines' => $short]);
            }

            $movements = [];
            foreach ($lines as $productId => $counted) {
                $difference = $counted - $levels[$productId]['on_hand'];

                if ($difference !== 0) {
                    $movements[] = $this->post->handle($productId, $warehouse->id, $difference, MovementType::Count, $actor);
                }
            }

            $this->audit->record('stock.counted', $warehouse, $actor, ['levels' => $levels], ['counted' => $lines, 'movements' => array_column($movements, 'id')]);

            return $movements;
        }, attempts: 3);
    }

    /** @return list<string> numbers of the orders holding the reservation */
    private function holders(int $productId, int $warehouseId): array
    {
        /** @var list<string> $numbers */
        $numbers = DB::table('orders')->join('order_lines', 'order_lines.order_id', '=', 'orders.id')
            ->where('order_lines.product_id', $productId)->where('orders.warehouse_id', $warehouseId)
            ->whereIn('orders.status', OrderStatus::reserving())->orderBy('orders.id')->pluck('orders.number')->all();

        return $numbers;
    }
}
