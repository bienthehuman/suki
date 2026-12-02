<?php

declare(strict_types=1);

namespace App\Actions\Transfers;

use App\Actions\Orders\OrderLines;
use App\Actions\Stock\StockAccess;
use App\Domain\Transfers\TransferStatus;
use App\Models\Product;
use App\Models\StockTransfer;
use App\Models\StockTransferLine;
use App\Models\User;
use App\Models\Warehouse;
use App\Support\Audit\AuditLogger;
use App\Support\Numbers\NextNumber;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** An admin plans a move of stock. It reserves nothing (D22): shipping checks what is there. */
final class CreateTransfer
{
    public function __construct(private readonly StockAccess $stock, private readonly NextNumber $number, private readonly AuditLogger $audit) {}

    /** @param array<int, int> $lines productId => qty */
    public function handle(int $fromId, int $toId, array $lines, User $actor): StockTransfer
    {
        Gate::forUser($actor)->authorize('manage', StockTransfer::class);
        $this->stock->checkLines($lines, 1);

        if (count($lines) > OrderLines::MAX) {
            throw ValidationException::withMessages(['lines' => 'A transfer has at most '.OrderLines::MAX.' lines.']);
        }
        if ($fromId === $toId) {
            throw ValidationException::withMessages(['to_warehouse_id' => 'Choose a different warehouse to send to.']);
        }
        foreach (['from_warehouse_id' => $fromId, 'to_warehouse_id' => $toId] as $field => $id) {
            if (! Warehouse::query()->whereKey($id)->where('is_active', true)->exists()) {
                throw ValidationException::withMessages([$field => 'Choose an active warehouse.']);
            }
        }
        $missing = array_diff(array_keys($lines), Product::query()->whereKey(array_keys($lines))->pluck('id')->map(fn (mixed $id): int => is_numeric($id) ? (int) $id : 0)->all());
        if ($missing !== []) {
            throw ValidationException::withMessages(['lines' => array_values(array_map(fn (int $id): string => "Product {$id} does not exist.", $missing))]);
        }
        ksort($lines);

        return DB::transaction(function () use ($fromId, $toId, $lines, $actor): StockTransfer {
            $transfer = StockTransfer::query()->create([
                'number' => $this->number->handle('transfer'),
                'from_warehouse_id' => $fromId,
                'to_warehouse_id' => $toId,
                'status' => TransferStatus::Open,
                'created_by' => $actor->id,
            ]);
            foreach ($lines as $productId => $qty) {
                StockTransferLine::query()->create(['stock_transfer_id' => $transfer->id, 'product_id' => $productId, 'qty' => $qty]);
            }
            $this->audit->record('transfer.created', $transfer, $actor, after: ['number' => $transfer->number, 'from' => $fromId, 'to' => $toId, 'lines' => $lines]);

            return $transfer->refresh();
        }, attempts: 3);
    }
}
