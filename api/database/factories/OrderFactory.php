<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Orders\OrderStatus;
use App\Models\Customer;
use App\Models\Order;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Order> */
class OrderFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'number' => fake()->unique()->bothify('SO-####-######'),
            'customer_id' => Customer::factory(),
            'warehouse_id' => Warehouse::factory(),
            'status' => OrderStatus::Draft,
            'placed_by' => User::factory(),
        ];
    }
}
