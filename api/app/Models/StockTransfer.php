<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Transfers\TransferStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $number
 * @property int $from_warehouse_id
 * @property int $to_warehouse_id
 * @property TransferStatus $status
 * @property string|null $reason why it was cancelled
 * @property int $created_by
 * @property int|null $shipped_by
 * @property Carbon|null $shipped_at
 * @property int|null $received_by
 * @property Carbon|null $received_at
 * @property int|null $cancelled_by
 * @property Carbon|null $cancelled_at
 * @property Carbon $created_at
 */
#[Fillable(['number', 'from_warehouse_id', 'to_warehouse_id', 'status', 'created_by'])]
class StockTransfer extends Model
{
    /** @return HasMany<StockTransferLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(StockTransferLine::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'from_warehouse_id' => 'integer', 'to_warehouse_id' => 'integer', 'status' => TransferStatus::class, 'created_by' => 'integer',
            'shipped_by' => 'integer', 'shipped_at' => 'datetime', 'received_by' => 'integer', 'received_at' => 'datetime', 'cancelled_by' => 'integer', 'cancelled_at' => 'datetime',
        ];
    }
}
