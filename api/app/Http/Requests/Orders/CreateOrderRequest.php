<?php

declare(strict_types=1);

namespace App\Http\Requests\Orders;

final class CreateOrderRequest extends LinesRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        // Required for sales reps. Customer users may leave it out.
        return ['customer_id' => ['sometimes', 'integer', 'min:1'], ...$this->lineRules()];
    }
}
