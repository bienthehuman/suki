<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Domain\Money;
use App\Models\Customer;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * What a customer user sees of their own credit (D9).
 *
 * @mixin Customer
 */
final class CreditResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $exposure = $this->exposure ?? Money::zero();

        return [
            'is_on_hold' => $this->is_on_hold,
            /** @var array{amount: int, formatted: string} */
            'credit_limit' => $this->credit_limit->jsonSerialize(),
            /** @var array{amount: int, formatted: string} Open orders plus unpaid invoices. */
            'exposure' => $exposure->jsonSerialize(),
            /** @var array{amount: int, formatted: string} Below zero when over the limit. */
            'available_credit' => $this->credit_limit->minus($exposure)->jsonSerialize(),
        ];
    }
}
