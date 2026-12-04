<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Invoice;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Invoice */
final class InvoiceResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'number' => $this->number,
            'order_id' => $this->order_id,
            'order_number' => $this->order->number,
            'customer_id' => $this->order->customer_id,
            'customer_name' => $this->order->customer->name,
            'status' => $this->status(),
            /** @var array{amount: int, formatted: string} */
            'amount' => $this->amount->jsonSerialize(),
            'issued_at' => $this->issued_at->toIso8601ZuluString(),
            'due_date' => $this->due_date->toDateString(),
            'paid_at' => $this->paid_at?->toIso8601ZuluString(),
            'voided_at' => $this->voided_at?->toIso8601ZuluString(),
            'void_reason' => $this->void_reason,
        ];
    }
}
