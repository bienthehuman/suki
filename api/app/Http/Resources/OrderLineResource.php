<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\OrderLine;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin OrderLine */
final class OrderLineResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'product_id' => $this->product_id,
            'sku' => $this->product->sku,
            'name' => $this->product->name,
            'unit' => $this->product->unit,
            'qty' => $this->qty,
            /** @var array{amount: int, formatted: string}|null Set when the order is submitted. */
            'unit_price' => $this->unit_price?->jsonSerialize(),
            /** @var array{amount: int, formatted: string}|null Set when the order is submitted. */
            'line_total' => $this->line_total?->jsonSerialize(),
        ];
    }
}
