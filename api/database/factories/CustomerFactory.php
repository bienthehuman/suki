<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Money;
use App\Models\Customer;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Customer> */
class CustomerFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'code' => fake()->unique()->bothify('CUST-####??'),
            'name' => fake()->company(),
            'credit_limit' => Money::centavos(10_000_000),
            'payment_terms_days' => 30,
        ];
    }
}
