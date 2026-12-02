<?php

declare(strict_types=1);

namespace App\Domain\Pricing;

use App\Domain\Money;

/** What one viewer is shown: the price of one unit, and their tiers if they have any. */
final readonly class ShownPrice
{
    /** @param array<int, Money> $tiers min_qty => unit price */
    public function __construct(public Money $price, public array $tiers = []) {}
}
