<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Domain\Orders\OrderStatus;
use App\Models\Invoice;
use App\Models\Order;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Order */
final class OrderResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        // Prices are set at submit. A draft cancelled before then never had any.
        $priced = $this->submitted_at !== null;

        return [
            'id' => $this->id,
            'number' => $this->number,
            'customer_id' => $this->customer_id,
            'customer_name' => $this->customer->name,
            // Where its stock is reserved and picked. A rep can change it while it is a draft.
            'warehouse_id' => $this->warehouse_id,
            'status' => $this->status,
            // Send it back when changing or submitting the draft.
            'version' => $this->version,
            /** @var array{amount: int, formatted: string}|null Null until the order is submitted. */
            'subtotal' => $priced ? $this->subtotal->jsonSerialize() : null,
            /** @var array{amount: int, formatted: string}|null Null until the order is submitted. */
            'total' => $priced ? $this->total->jsonSerialize() : null,
            'placed_by' => $this->placed_by,
            'submitted_at' => $this->submitted_at?->toIso8601ZuluString(),
            'approved_at' => $this->approved_at?->toIso8601ZuluString(),
            'shipped_at' => $this->shipped_at?->toIso8601ZuluString(),
            'cancelled_at' => $this->cancelled_at?->toIso8601ZuluString(),
            'rejection_reason' => $this->rejection_reason,
            'cancellation_reason' => $this->cancellation_reason,
            // The invoice that stands: none until invoiced, and none again once it is voided.
            'invoice' => $this->status === OrderStatus::Invoiced
                ? Invoice::query()->where('order_id', $this->id)->whereNull('voided_at')->first(['id', 'number'])?->only(['id', 'number'])
                : null,
            'lines' => OrderLineResource::collection($this->lines()->with('product')->orderBy('id')->get()),
        ];
    }
}
