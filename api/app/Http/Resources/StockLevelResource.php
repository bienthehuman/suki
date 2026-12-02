<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use stdClass;

/**
 * A joined row, not a model: stock_levels has no id of its own.
 *
 * @property-read stdClass $resource
 */
final class StockLevelResource extends JsonResource
{
    /** @return array{product_id: int, warehouse_id: int, sku: string, barcode: string, name: string, unit: string, is_active: bool, on_hand: int, reserved: int, available: int, reorder_point: int} */
    public function toArray(Request $request): array
    {
        /** @var stdClass&object{product_id: int|string, warehouse_id: int|string, sku: string, barcode: string, name: string, unit: string, is_active: bool|int|string, on_hand: int|string, reserved: int|string, reorder_point: int|string} $row */
        $row = $this->resource;

        return [
            'product_id' => (int) $row->product_id,
            'warehouse_id' => (int) $row->warehouse_id,
            'sku' => $row->sku,
            'barcode' => $row->barcode,
            'name' => $row->name,
            'unit' => $row->unit,
            'is_active' => (bool) $row->is_active,
            'on_hand' => (int) $row->on_hand,
            'reserved' => (int) $row->reserved,
            'available' => (int) $row->on_hand - (int) $row->reserved,
            'reorder_point' => (int) $row->reorder_point,
        ];
    }
}
