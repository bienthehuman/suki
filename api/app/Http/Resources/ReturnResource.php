<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\OrderReturn;
use App\Models\OrderReturnLine;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A return, without prices: warehouse staff see it too.
 *
 * @mixin OrderReturn
 */
final class ReturnResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'number' => $this->number,
            'order_id' => $this->order_id,
            'order_number' => $this->order->number,
            'customer_name' => $this->order->customer->name,
            'warehouse_id' => $this->warehouse_id,
            'status' => $this->status,
            // Why the goods came back.
            'reason' => $this->reason,
            'rejection_reason' => $this->rejection_reason,
            'recorded_by_name' => $this->recorder->name,
            'created_at' => $this->created_at->toIso8601ZuluString(),
            'decided_at' => $this->decided_at?->toIso8601ZuluString(),
            // Left out of the list.
            'lines' => $this->whenLoaded('lines', fn (): array => $this->lines->sortBy('product_id')->values()->map(fn (OrderReturnLine $line): array => [
                'product_id' => $line->product_id,
                'sku' => $line->product->sku,
                'name' => $line->product->name,
                'unit' => $line->product->unit,
                'qty' => $line->qty,
            ])->all()),
        ];
    }
}
