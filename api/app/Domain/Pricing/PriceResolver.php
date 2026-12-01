<?php

declare(strict_types=1);

namespace App\Domain\Pricing;

use App\Domain\Money;
use InvalidArgumentException;

/**
 * The unit price for a quantity: the tier with the highest min_qty the quantity
 * reaches, or the base price if it reaches none. The tier decides even when it is
 * dearer than a lower one or than the base price: the list is what was agreed.
 */
final class PriceResolver
{
    /** @param array<int, Money> $tiers min_qty => unit price, in any order */
    public static function unitPrice(Money $base, array $tiers, int $qty): Money
    {
        if ($qty < 1) {
            throw new InvalidArgumentException("There is no price for {$qty} units.");
        }

        krsort($tiers);

        foreach ($tiers as $minQty => $price) {
            if ($qty >= $minQty) {
                return $price;
            }
        }

        return $base;
    }
}
