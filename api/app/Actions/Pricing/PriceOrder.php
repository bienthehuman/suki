<?php

declare(strict_types=1);

namespace App\Actions\Pricing;

use App\Domain\Orders\OrderStatus;
use App\Domain\Pricing\Quote;
use App\Models\Order;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Copies a quote into a draft, as part of submitting it. From then on the order
 * keeps its prices, whatever happens to the price list. Internal: the caller holds
 * the order's row, and owns the transaction and the audit row.
 *
 * Call it after CheckCredit, never before: on SQL Server the exposure sum waits for
 * order rows others have written, so submits that write first deadlock on each other.
 */
final class PriceOrder
{
    public function handle(Order $order, Quote $quote): void
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('PriceOrder runs inside the transaction of the action that calls it.');
        }

        if ($order->status !== OrderStatus::Draft || $order->id !== $quote->orderId) {
            throw new LogicException('Only a draft is priced, and only from its own quote.');
        }

        foreach ($order->lines()->get() as $line) {
            $line->unit_price = $quote->unitPrices[$line->product_id] ?? throw new LogicException('The lines changed after the quote.');
            $line->line_total = $line->unit_price->times($line->qty);
            $line->save();
        }

        $order->subtotal = $quote->total;
        $order->total = $quote->total; // no tax or discounts yet
        $order->save();
    }
}
