<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\OrderLine;
use App\Models\PickList;
use App\Models\PickListLine;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<PickListLine> */
class PickListLineFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'pick_list_id' => PickList::factory(),
            'order_line_id' => fn (array $row) => OrderLine::factory()->create(['order_id' => PickList::query()->whereKey($row['pick_list_id'])->value('order_id')])->id,
            'qty_to_pick' => 1,
        ];
    }
}
