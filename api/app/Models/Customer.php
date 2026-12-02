<?php

declare(strict_types=1);

namespace App\Models;

use App\Casts\MoneyCast;
use App\Domain\Money;
use App\Models\Scopes\OwnCompany;
use Database\Factories\CustomerFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $code
 * @property string $name
 * @property Money $credit_limit
 * @property int $payment_terms_days
 * @property int|null $price_list_id
 * @property int|null $sales_rep_id
 * @property int|null $warehouse_id home warehouse; null until set (HomeWarehouse)
 * @property bool $is_on_hold
 * @property string|null $hold_reason
 * @property bool $is_active
 */
#[Fillable(['code', 'name', 'credit_limit', 'payment_terms_days', 'sales_rep_id', 'price_list_id', 'warehouse_id'])]
#[ScopedBy(OwnCompany::class)]
class Customer extends Model
{
    /** Filled in for display (CreditExposure). Not a column. */
    public ?Money $exposure = null;

    /** @use HasFactory<CustomerFactory> */
    use HasFactory;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['price_list_id' => 'integer', 'sales_rep_id' => 'integer', 'warehouse_id' => 'integer', 'payment_terms_days' => 'integer', 'credit_limit' => MoneyCast::class, 'is_on_hold' => 'boolean', 'is_active' => 'boolean'];
    }
}
