<?php

declare(strict_types=1);

namespace App\Actions\Catalog;

use App\Domain\Money;
use App\Models\PriceList;
use App\Models\PriceListItem;
use App\Models\Product;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class AddPriceListItem
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function handle(int $listId, int $productId, int $minQty, Money $price, User $actor): PriceListItem
    {
        Gate::forUser($actor)->authorize('manage', PriceList::class);
        $list = PriceList::query()->findOrFail($listId);
        Product::query()->find($productId) ?? throw ValidationException::withMessages(['product_id' => 'No such product.']);

        return CatalogWrite::run('min_qty', 'This product already has a price from that quantity.', function () use ($list, $productId, $minQty, $price, $actor): PriceListItem {
            $item = PriceListItem::query()->create(['price_list_id' => $list->id, 'product_id' => $productId, 'min_qty' => $minQty, 'unit_price' => $price]);
            $this->audit->record('price_list.item_added', $item, $actor, after: $item->attributesToArray());

            return $item;
        });
    }
}
