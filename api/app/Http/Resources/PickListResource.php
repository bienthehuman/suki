<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\PickList;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * What warehouse staff see of an order: no prices or totals (D8).
 *
 * @mixin PickList
 */
final class PickListResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'order_id' => $this->order_id,
            'order_number' => $this->order->number,
            'order_status' => $this->order->status,
            'warehouse_id' => $this->warehouse_id,
            'status' => $this->status,
            'assigned_to' => $this->assigned_to,
            // Who has it, by name, so a manager can see whose it is before reassigning it.
            'assignee_name' => $this->assignee?->name,
            'lines' => PickListLineResource::collection($this->relationLoaded('lines') ? $this->lines->sortBy('id')->values() : $this->lines()->with('orderLine.product')->orderBy('id')->get()),
        ];
    }
}
