<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Orders\PickListStatus;
use Database\Factories\PickListFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $order_id
 * @property int $warehouse_id
 * @property PickListStatus $status
 * @property int|null $assigned_to
 * @property Carbon $created_at
 * @property Carbon|null $voided_at
 * @property-read Order $order
 * @property-read User|null $assignee
 */
#[Fillable(['order_id', 'warehouse_id', 'status', 'created_at'])]
class PickList extends Model
{
    /** @use HasFactory<PickListFactory> */
    use HasFactory;

    public $timestamps = false;

    /** @return HasMany<PickListLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(PickListLine::class);
    }

    /** @return BelongsTo<User, $this> */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['order_id' => 'integer', 'warehouse_id' => 'integer', 'assigned_to' => 'integer', 'status' => PickListStatus::class, 'created_at' => 'datetime', 'voided_at' => 'datetime'];
    }
}
