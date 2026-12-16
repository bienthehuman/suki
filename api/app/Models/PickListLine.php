<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Orders\PickSource;
use Database\Factories\PickListLineFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $pick_list_id
 * @property int $order_line_id
 * @property int $qty_to_pick
 * @property int $qty_picked
 * @property int|null $picked_by
 * @property Carbon|null $picked_at
 * @property PickSource|null $pick_source
 * @property-read OrderLine $orderLine
 */
#[Fillable(['pick_list_id', 'order_line_id', 'qty_to_pick'])]
class PickListLine extends Model
{
    /** @use HasFactory<PickListLineFactory> */
    use HasFactory;

    public $timestamps = false;

    /** @return BelongsTo<OrderLine, $this> */
    public function orderLine(): BelongsTo
    {
        return $this->belongsTo(OrderLine::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['pick_list_id' => 'integer', 'order_line_id' => 'integer', 'qty_to_pick' => 'integer', 'qty_picked' => 'integer', 'picked_by' => 'integer', 'picked_at' => 'datetime', 'pick_source' => PickSource::class];
    }
}
