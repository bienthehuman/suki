<?php

declare(strict_types=1);

namespace App\Actions\Stock;

use App\Actions\Orders\OrderLines;
use App\Domain\Stock\MovementType;
use App\Models\StockMovement;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;

final class ReceiveStock
{
    public function __construct(private readonly StockAccess $access, private readonly OrderLines $orderLines, private readonly LockStockLevels $lock, private readonly PostStockMovement $post, private readonly AuditLogger $audit) {}

    /**
     * @param  array<int, int>  $lines  productId => qty received
     * @return list<StockMovement>
     */
    public function handle(int $warehouseId, array $lines, User $actor): array
    {
        $warehouse = $this->access->check($actor, 'receive', $warehouseId);
        $this->access->checkLines($lines, 1);
        $this->orderLines->checkActive($lines);

        return DB::transaction(function () use ($warehouse, $lines, $actor): array {
            $this->lock->handle($warehouse->id, array_keys($lines));
            $movements = [];

            foreach ($lines as $productId => $qty) {
                $movements[] = $this->post->handle($productId, $warehouse->id, $qty, MovementType::Receipt, $actor);
            }

            $this->audit->record('stock.received', $warehouse, $actor, after: ['movements' => array_column($movements, 'id'), 'lines' => $lines]);

            return $movements;
        }, attempts: 3);
    }
}
