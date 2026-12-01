<?php

declare(strict_types=1);

namespace App\Models;

use App\Casts\MoneyCast;
use App\Domain\Invoices\InvoiceStatus;
use App\Domain\Money;
use App\Models\Scopes\OwnCompany;
use Database\Factories\InvoiceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $order_id
 * @property string $number
 * @property Money $amount
 * @property Carbon $issued_at
 * @property Carbon $due_date
 * @property Carbon|null $paid_at
 * @property int|null $paid_recorded_by
 * @property Carbon|null $voided_at
 * @property string|null $void_reason
 * @property-read Order $order
 */
#[Fillable(['order_id', 'number', 'amount', 'issued_at', 'due_date'])]
#[ScopedBy(OwnCompany::class)]
class Invoice extends Model
{
    /** @use HasFactory<InvoiceFactory> */
    use HasFactory;

    /** Due dates are calendar days where the business is. */
    public const string TIMEZONE = 'Asia/Manila';

    public $timestamps = false;

    public function status(): InvoiceStatus
    {
        return match (true) {
            $this->voided_at !== null => InvoiceStatus::Void,
            $this->paid_at !== null => InvoiceStatus::Paid,
            $this->due_date->toDateString() < now(self::TIMEZONE)->toDateString() => InvoiceStatus::Overdue,
            default => InvoiceStatus::Open,
        };
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['order_id' => 'integer', 'amount' => MoneyCast::class, 'issued_at' => 'datetime', 'due_date' => 'date', 'paid_at' => 'datetime', 'paid_recorded_by' => 'integer', 'voided_at' => 'datetime'];
    }
}
