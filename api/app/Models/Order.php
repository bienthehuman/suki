<?php

declare(strict_types=1);

namespace App\Models;

use App\Casts\MoneyCast;
use App\Domain\Money;
use App\Domain\Orders\OrderStatus;
use App\Models\Scopes\OwnCompany;
use Database\Factories\OrderFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $number
 * @property int $customer_id
 * @property int $warehouse_id
 * @property OrderStatus $status
 * @property Money $subtotal
 * @property Money $total
 * @property int $placed_by
 * @property int $version
 * @property Carbon|null $submitted_at
 * @property Carbon|null $approved_at
 * @property int|null $approved_by
 * @property Carbon|null $cancelled_at
 * @property string|null $cancellation_reason
 * @property string|null $rejection_reason
 * @property Carbon|null $shipped_at
 * @property-read Customer $customer
 */
#[Fillable(['number', 'customer_id', 'warehouse_id', 'status', 'placed_by'])]
#[ScopedBy(OwnCompany::class)]
class Order extends Model
{
    /** @use HasFactory<OrderFactory> */
    use HasFactory;

    /** @return HasMany<OrderLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(OrderLine::class);
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['customer_id' => 'integer', 'warehouse_id' => 'integer', 'placed_by' => 'integer', 'approved_by' => 'integer', 'status' => OrderStatus::class, 'subtotal' => MoneyCast::class, 'total' => MoneyCast::class, 'version' => 'integer', 'submitted_at' => 'datetime', 'approved_at' => 'datetime', 'cancelled_at' => 'datetime', 'shipped_at' => 'datetime'];
    }
}
