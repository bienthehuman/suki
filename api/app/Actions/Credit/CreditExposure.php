<?php

declare(strict_types=1);

namespace App\Actions\Credit;

use App\Domain\Money;
use App\Domain\Orders\OrderStatus;
use Illuminate\Support\Facades\DB;

/**
 * What a customer owes or has ordered: open orders plus unpaid invoices
 * (docs/DATA_MODEL.md). For display it may be a moment old. A decision needs the
 * customer lock: use CheckCredit.
 */
final class CreditExposure
{
    public function handle(int $customerId): Money
    {
        return $this->many([$customerId])[$customerId];
    }

    /**
     * @param  list<int>  $customerIds
     * @return array<int, Money>
     */
    public function many(array $customerIds): array
    {
        $totals = array_fill_keys($customerIds, Money::zero());

        // Orders first. If an order is invoiced between the two reads, it then counts
        // twice for a moment, which is the safe way to be wrong.
        $orders = DB::table('orders')->whereIn('customer_id', $customerIds)->whereIn('status', OrderStatus::exposing())
            ->groupBy('customer_id')->selectRaw('customer_id, SUM(total) AS owed')->get();

        $invoices = DB::table('invoices')->join('orders', 'orders.id', '=', 'invoices.order_id')
            ->whereIn('orders.customer_id', $customerIds)->whereNull('invoices.paid_at')->whereNull('invoices.voided_at')
            ->groupBy('orders.customer_id')->selectRaw('orders.customer_id, SUM(invoices.amount) AS owed')->get();

        foreach ([...$orders, ...$invoices] as $row) {
            /** @var object{customer_id: int|string, owed: int|string} $row */
            $id = (int) $row->customer_id;
            $totals[$id] = $totals[$id]->plus(Money::fromDatabase($row->owed));
        }

        return $totals;
    }
}
