<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\StockTransfer;
use App\Models\StockTransferLine;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin StockTransfer */
final class TransferResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'number' => $this->number,
            'from_warehouse_id' => $this->from_warehouse_id,
            'to_warehouse_id' => $this->to_warehouse_id,
            'status' => $this->status,
            // Why it was cancelled.
            'reason' => $this->reason,
            'created_by' => $this->created_by,
            'created_at' => $this->created_at->toIso8601ZuluString(),
            'shipped_at' => $this->shipped_at?->toIso8601ZuluString(),
            'received_at' => $this->received_at?->toIso8601ZuluString(),
            'cancelled_at' => $this->cancelled_at?->toIso8601ZuluString(),
            // Left out of the list.
            'lines' => $this->whenLoaded('lines', fn (): array => $this->lines->sortBy('product_id')->values()->map(fn (StockTransferLine $line): array => [
                'product_id' => $line->product_id,
                'sku' => $line->product->sku,
                'name' => $line->product->name,
                'qty' => $line->qty,
                'qty_received' => $line->qty_received,
                'lost' => $line->qty_received === null ? 0 : $line->qty - $line->qty_received,
                'lost_reason' => $line->lost_reason,
            ])->all()),
        ];
    }
}
