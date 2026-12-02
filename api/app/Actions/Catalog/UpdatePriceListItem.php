<?php

declare(strict_types=1);

namespace App\Actions\Catalog;

use App\Domain\Money;
use App\Models\PriceList;
use App\Models\PriceListItem;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class UpdatePriceListItem
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function handle(int $listId, int $itemId, Money $price, User $actor): PriceListItem
    {
        Gate::forUser($actor)->authorize('manage', PriceList::class);

        return DB::transaction(function () use ($listId, $itemId, $price, $actor): PriceListItem {
            $item = PriceListItem::query()->where('price_list_id', $listId)->lockForUpdate()->findOrFail($itemId);
            $before = $item->attributesToArray();
            $item->update(['unit_price' => $price]);
            $this->audit->record('price_list.item_updated', $item, $actor, $before, $item->attributesToArray());

            return $item;
        }, attempts: 3);
    }
}
