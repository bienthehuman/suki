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
        // Orders first. If an order is invoiced between the two reads, it then counts
        // twice for a moment, which is the safe way to be wrong.
        $orders = DB::table('orders')->where('customer_id', $customerId)->whereIn('status', OrderStatus::exposing())->sum('total');

        $invoices = DB::table('invoices')->join('orders', 'orders.id', '=', 'invoices.order_id')
            ->where('orders.customer_id', $customerId)->whereNull('invoices.paid_at')->whereNull('invoices.voided_at')->sum('invoices.amount');

        return Money::fromDatabase($orders)->plus(Money::fromDatabase($invoices));
    }
}
