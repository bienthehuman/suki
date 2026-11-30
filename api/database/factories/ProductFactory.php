<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Money;
use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Product> */
class ProductFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'sku' => fake()->unique()->bothify('SKU-#####??'),
            'barcode' => fake()->unique()->numerify('#############'),
            'name' => fake()->words(3, true),
            'unit' => 'pc',
            'base_price' => Money::centavos(fake()->numberBetween(1_000, 500_000)),
            'reorder_point' => 10,
        ];
    }
}
