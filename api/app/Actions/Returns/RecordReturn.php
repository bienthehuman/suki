<?php

declare(strict_types=1);

namespace App\Actions\Returns;

use App\Actions\Orders\OrderLines;
use App\Actions\Stock\StockAccess;
use App\Domain\Orders\InvalidTransition;
use App\Domain\Returns\ReturnStatus;
use App\Models\Order;
use App\Models\OrderReturn;
use App\Models\OrderReturnLine;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use App\Support\Numbers\NextNumber;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Warehouse staff record goods that came back from a shipped order of their warehouse.
 * Nothing moves yet: the goods wait aside until a sales manager approves (D14). Each line
 * is capped at what was shipped less what is already pending or approved, checked under
 * the order's lock so two returns can't both take the same units.
 */
final class RecordReturn
{
    public function __construct(
        private readonly ReturnAccess $access,
        private readonly StockAccess $stock,
        private readonly OrderLines $orderLines,
        private readonly NextNumber $number,
        private readonly AuditLogger $audit,
    ) {}

    /** @param array<int, int> $lines productId => qty coming back */
    public function handle(int $orderId, array $lines, string $reason, User $actor): OrderReturn
    {
        $seen = $this->access->orderFor($actor, $orderId);
        $reason = $this->stock->reason($reason);
        $this->stock->checkLines($lines, 1);
        $shipped = $this->orderLines->of($seen);
        foreach (array_keys($lines) as $productId) {
            if (! isset($shipped[$productId])) {
                throw ValidationException::withMessages(['lines' => "Product {$productId} wasn't on {$seen->number}."]);
            }
        }
        ksort($lines);

        return DB::transaction(function () use ($seen, $shipped, $lines, $reason, $actor): OrderReturn {
            $order = Order::query()->lockForUpdate()->findOrFail($seen->id);
            if (! in_array($order->status, ReturnAccess::RETURNABLE, true)) {
                throw new InvalidTransition("Only shipped goods can come back, and {$order->number} is {$order->status->value}.", ['status' => $order->status->value]);
            }
            $number = $this->number->handle('return');
            $this->checkLeft($order->id, $shipped, $lines);

            $return = OrderReturn::query()->create([
                'number' => $number,
                'order_id' => $order->id,
                'warehouse_id' => $order->warehouse_id,
                'status' => ReturnStatus::Pending,
                'reason' => $reason,
                'recorded_by' => $actor->id,
            ]);
            foreach ($lines as $productId => $qty) {
                OrderReturnLine::query()->create(['order_return_id' => $return->id, 'product_id' => $productId, 'qty' => $qty]);
            }
            $this->audit->record('return.recorded', $return, $actor, after: ['number' => $number, 'order_id' => $order->id, 'lines' => $lines, 'reason' => $reason]);

            return $return->refresh();
        }, attempts: 3);
    }

    /**
     * @param  array<int, int>  $shipped
     * @param  array<int, int>  $lines
     */
    private function checkLeft(int $orderId, array $shipped, array $lines): void
    {
        $pending = $this->access->returned($orderId, pending: true);
        $approved = $this->access->returned($orderId, pending: false);
        $messages = [];
        foreach ($lines as $productId => $qty) {
            $left = $shipped[$productId] - ($pending[$productId] ?? 0) - ($approved[$productId] ?? 0);
            if ($qty > $left) {
                $messages[] = "Product {$productId}: {$left} of the {$shipped[$productId]} shipped can still come back.";
            }
        }
        if ($messages !== []) {
            throw ValidationException::withMessages(['lines' => $messages]);
        }
    }
}
