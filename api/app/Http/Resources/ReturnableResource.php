<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Actions\Returns\ReturnAccess;
use App\Models\Order;
use App\Models\OrderLine;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A shipped order as warehouse staff need it to record a return: what was shipped, what is
 * already back or waiting for approval, and what can still come back. No prices.
 *
 * @mixin Order
 */
final class ReturnableResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $access = app(ReturnAccess::class);
        $pending = $access->returned($this->id, pending: true);
        $approved = $access->returned($this->id, pending: false);

        return [
            'order_id' => $this->id,
            'order_number' => $this->number,
            'customer_name' => $this->customer->name,
            'shipped_at' => $this->shipped_at?->toIso8601ZuluString(),
            'lines' => $this->lines->sortBy('id')->values()->map(fn (OrderLine $line): array => [
                'product_id' => $line->product_id,
                'sku' => $line->product->sku,
                'name' => $line->product->name,
                'unit' => $line->product->unit,
                'shipped' => $line->qty,
                'returned' => $approved[$line->product_id] ?? 0,
                'pending' => $pending[$line->product_id] ?? 0,
                'returnable' => $line->qty - ($approved[$line->product_id] ?? 0) - ($pending[$line->product_id] ?? 0),
            ])->all(),
        ];
    }
}
