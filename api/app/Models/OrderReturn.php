<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Returns\ReturnStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Goods a customer sent back from a shipped order (D14).
 *
 * @property int $id
 * @property string $number
 * @property int $order_id
 * @property int $warehouse_id the order's, where the goods come back to
 * @property ReturnStatus $status
 * @property string $reason why the goods came back
 * @property string|null $rejection_reason
 * @property int $recorded_by
 * @property int|null $decided_by
 * @property Carbon|null $decided_at
 * @property Carbon $created_at
 * @property-read Order $order
 * @property-read User $recorder
 */
#[Fillable(['number', 'order_id', 'warehouse_id', 'status', 'reason', 'recorded_by'])]
class OrderReturn extends Model
{
    /** @return HasMany<OrderReturnLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(OrderReturnLine::class);
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return BelongsTo<User, $this> */
    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'order_id' => 'integer', 'warehouse_id' => 'integer', 'status' => ReturnStatus::class,
            'recorded_by' => 'integer', 'decided_by' => 'integer', 'decided_at' => 'datetime',
        ];
    }
}
