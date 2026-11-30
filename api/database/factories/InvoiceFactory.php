<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Money;
use App\Models\Invoice;
use App\Models\Order;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Invoice> */
class InvoiceFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'order_id' => Order::factory(),
            'number' => fake()->unique()->bothify('INV-####-######'),
            'amount' => Money::centavos(10_000),
            'issued_at' => now(),
            'due_date' => now()->addDays(30)->toDateString(),
        ];
    }
}
