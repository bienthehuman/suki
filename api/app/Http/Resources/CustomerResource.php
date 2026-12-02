<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Domain\Money;
use App\Models\Customer;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Customer */
final class CustomerResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $exposure = $this->exposure ?? Money::zero();

        return [
            'id' => $this->id,
            'code' => $this->code,
            'name' => $this->name,
            'is_active' => $this->is_active,
            'is_on_hold' => $this->is_on_hold,
            'hold_reason' => $this->hold_reason,
            'payment_terms_days' => $this->payment_terms_days,
            'price_list_id' => $this->price_list_id,
            'sales_rep_id' => $this->sales_rep_id,
            // Where new orders go. Null until set: they go to the first active warehouse.
            'warehouse_id' => $this->warehouse_id,
            /** @var array{amount: int, formatted: string} */
            'credit_limit' => $this->credit_limit->jsonSerialize(),
            /** @var array{amount: int, formatted: string} Open orders plus unpaid invoices. */
            'exposure' => $exposure->jsonSerialize(),
            /** @var array{amount: int, formatted: string} Below zero when over the limit. */
            'available_credit' => $this->credit_limit->minus($exposure)->jsonSerialize(),
        ];
    }
}
