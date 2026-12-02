<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Stock\MovementType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $product_id
 * @property int $warehouse_id
 * @property int $qty
 * @property MovementType $type
 * @property string|null $reason
 * @property string|null $reference_type
 * @property int|null $reference_id
 * @property int|null $reverses_movement_id
 * @property int $created_by
 * @property Carbon $created_at
 */
#[Fillable(['product_id', 'warehouse_id', 'qty', 'type', 'reason', 'reference_type', 'reference_id', 'reverses_movement_id', 'created_by', 'created_at'])]
class StockMovement extends Model
{
    public $timestamps = false;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['product_id' => 'integer', 'warehouse_id' => 'integer', 'reverses_movement_id' => 'integer', 'reference_id' => 'integer', 'created_by' => 'integer', 'qty' => 'integer', 'type' => MovementType::class, 'created_at' => 'datetime'];
    }
}
