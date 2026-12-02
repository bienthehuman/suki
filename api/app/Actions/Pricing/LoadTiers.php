<?php

declare(strict_types=1);

namespace App\Actions\Pricing;

use App\Domain\Money;
use App\Models\Customer;
use App\Models\PriceList;
use App\Models\PriceListItem;

/** A customer's tiers, from their price list if it is active. */
final class LoadTiers
{
    /**
     * @param  list<int>  $productIds
     * @return array<int, array<int, Money>> productId => min_qty => unit price
     */
    public function handle(Customer $customer, array $productIds): array
    {
        $listId = $customer->price_list_id === null ? null : PriceList::query()->whereKey($customer->price_list_id)->where('is_active', true)->value('id');
        $tiers = [];

        // Chunked: SQL Server takes at most 2,100 parameters.
        foreach ($listId === null ? [] : array_chunk($productIds, 500) as $ids) {
            foreach (PriceListItem::query()->where('price_list_id', $listId)->whereIn('product_id', $ids)->orderBy('min_qty')->get() as $item) {
                $tiers[$item->product_id][$item->min_qty] = $item->unit_price;
            }
        }

        return $tiers;
    }
}
