<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Money;
use App\Models\PriceList;
use App\Models\PriceListItem;
use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<PriceListItem> */
class PriceListItemFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'price_list_id' => PriceList::factory(),
            'product_id' => Product::factory(),
            'min_qty' => 1,
            'unit_price' => Money::centavos(1_000),
        ];
    }
}
