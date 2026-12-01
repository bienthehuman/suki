<?php

declare(strict_types=1);

namespace App\Actions\Pricing;

use App\Domain\Money;
use App\Domain\Pricing\Quote;
use App\Models\Customer;
use App\Models\Order;
use LogicException;

/** Prices a draft without writing anything, so credit can be checked before any row is locked. */
final class QuoteOrder
{
    public function __construct(private readonly ResolvePrices $prices) {}

    public function handle(Order $order, Customer $customer): Quote
    {
        if ($order->customer_id !== $customer->id) {
            throw new LogicException('An order is priced for its own customer only.');
        }

        $quantities = [];
        foreach ($order->lines()->get() as $line) {
            $quantities[$line->product_id] = $line->qty;
        }

        if ($quantities === []) {
            throw new LogicException('An order with no lines has no price.');
        }

        $prices = $this->prices->handle($customer, $quantities);
        $total = Money::zero();

        foreach ($quantities as $productId => $qty) {
            $total = $total->plus($prices[$productId]->times($qty));
        }

        return new Quote($order->id, $prices, $total);
    }
}
