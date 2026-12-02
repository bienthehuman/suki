<?php

declare(strict_types=1);

namespace App\Actions\Catalog;

use App\Models\PriceList;
use App\Models\PriceListItem;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/** Submitted orders copied their prices, so nothing points at an item. The audit row keeps it. */
final class RemovePriceListItem
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function handle(int $listId, int $itemId, User $actor): void
    {
        Gate::forUser($actor)->authorize('manage', PriceList::class);

        DB::transaction(function () use ($listId, $itemId, $actor): void {
            $item = PriceListItem::query()->where('price_list_id', $listId)->lockForUpdate()->findOrFail($itemId);
            $item->delete();
            $this->audit->record('price_list.item_removed', $item, $actor, $item->attributesToArray());
        }, attempts: 3);
    }
}
