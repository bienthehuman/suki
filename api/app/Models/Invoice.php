<?php

declare(strict_types=1);

namespace App\Models;

use App\Casts\MoneyCast;
use App\Domain\Money;
use Database\Factories\InvoiceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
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
 * @property Carbon|null $voided_at
 */
#[Fillable(['order_id', 'number', 'amount', 'issued_at', 'due_date'])]
class Invoice extends Model
{
    /** @use HasFactory<InvoiceFactory> */
    use HasFactory;

    public $timestamps = false;

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['order_id' => 'integer', 'amount' => MoneyCast::class, 'issued_at' => 'datetime', 'due_date' => 'date', 'paid_at' => 'datetime', 'voided_at' => 'datetime'];
    }
}
