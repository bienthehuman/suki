<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Orders\PickListStatus;
use App\Models\Order;
use App\Models\PickList;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<PickList> */
class PickListFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'order_id' => Order::factory(),
            'warehouse_id' => fn (array $row) => Order::query()->whereKey($row['order_id'])->value('warehouse_id'),
            'status' => PickListStatus::Open,
            'created_at' => now(),
        ];
    }
}
