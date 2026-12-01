<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Domain\Orders\OrderStatus;
use App\Models\Order;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * An order in a list: no lines. Fetch the order for those.
 *
 * @mixin Order
 */
final class OrderSummaryResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'number' => $this->number,
            'customer_id' => $this->customer_id,
            'customer_name' => $this->customer->name,
            'status' => $this->status,
            /** @var array{amount: int, formatted: string}|null Null while the order is a draft. */
            'total' => $this->status === OrderStatus::Draft ? null : $this->total->jsonSerialize(),
            'placed_by' => $this->placed_by,
            'submitted_at' => $this->submitted_at?->toIso8601ZuluString(),
        ];
    }
}
