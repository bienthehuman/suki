<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\PriceListItem;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin PriceListItem */
final class PriceListItemResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'product_id' => $this->product_id,
            'sku' => $this->product->sku,
            'name' => $this->product->name,
            'min_qty' => $this->min_qty,
            /** @var array{amount: int, formatted: string} */
            'unit_price' => $this->unit_price->jsonSerialize(),
        ];
    }
}
