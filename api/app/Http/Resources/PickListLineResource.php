<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\PickListLine;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin PickListLine */
final class PickListLineResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'product_id' => $this->orderLine->product_id,
            'sku' => $this->orderLine->product->sku,
            'barcode' => $this->orderLine->product->barcode,
            'name' => $this->orderLine->product->name,
            'unit' => $this->orderLine->product->unit,
            'qty_to_pick' => $this->qty_to_pick,
            'qty_picked' => $this->qty_picked,
            // How the last pick was scanned: camera, wedge or manual (S4). Null until picked.
            'pick_source' => $this->pick_source?->value,
        ];
    }
}
