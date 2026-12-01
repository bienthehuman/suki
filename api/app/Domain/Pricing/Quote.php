<?php

declare(strict_types=1);

namespace App\Domain\Pricing;

use App\Domain\Money;

/** What a draft costs its customer right now. Nothing is written until PriceOrder. */
final readonly class Quote
{
    /** @param array<int, Money> $unitPrices productId => unit price */
    public function __construct(public int $orderId, public array $unitPrices, public Money $total) {}
}
