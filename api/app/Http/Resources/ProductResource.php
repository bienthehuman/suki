<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Auth\Permission;
use App\Domain\Money;
use App\Models\Product;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Product */
final class ProductResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var User $user */
        $user = $request->user();

        return [
            'id' => $this->id,
            'sku' => $this->sku,
            'barcode' => $this->barcode,
            'name' => $this->name,
            'unit' => $this->unit,
            'is_active' => $this->is_active,
            // Staff only.
            'reorder_point' => $this->when($user->hasPermission(Permission::StockView), $this->reorder_point),
            /** @var int Units that can be ordered now in one warehouse (see the list's description). Left out when no warehouse applies. */
            'available' => $this->when($this->available !== null, fn (): ?int => $this->available),
            /** @var array{amount: int, formatted: string} For one unit, as the caller may see it. Left out for warehouse staff. */
            'price' => $this->when($this->shown !== null, fn (): ?array => $this->shown?->price->jsonSerialize()),
            /** @var list<array{min_qty: int, unit_price: array{amount: int, formatted: string}}> The customer's price from each quantity. Left out for warehouse staff. */
            'tiers' => $this->when($this->shown !== null, fn (): array => array_map(fn (int $qty, Money $price): array => ['min_qty' => $qty, 'unit_price' => $price->jsonSerialize()], array_keys($this->shown->tiers ?? []), $this->shown->tiers ?? [])),
        ];
    }
}
