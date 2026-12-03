<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Domain\Orders\OrderStatus;
use App\Models\Order;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Order */
final class OrderResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $draft = $this->status === OrderStatus::Draft;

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
            /** @var array{amount: int, formatted: string}|null Null while the order is a draft. */
            'subtotal' => $draft ? null : $this->subtotal->jsonSerialize(),
            /** @var array{amount: int, formatted: string}|null Null while the order is a draft. */
            'total' => $draft ? null : $this->total->jsonSerialize(),
            'placed_by' => $this->placed_by,
            'submitted_at' => $this->submitted_at?->toIso8601ZuluString(),
            'approved_at' => $this->approved_at?->toIso8601ZuluString(),
            'shipped_at' => $this->shipped_at?->toIso8601ZuluString(),
            'cancelled_at' => $this->cancelled_at?->toIso8601ZuluString(),
            'rejection_reason' => $this->rejection_reason,
            'cancellation_reason' => $this->cancellation_reason,
            'lines' => OrderLineResource::collection($this->lines()->with('product')->orderBy('id')->get()),
        ];
    }
}
