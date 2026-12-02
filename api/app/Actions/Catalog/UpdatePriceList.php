<?php

declare(strict_types=1);

namespace App\Actions\Catalog;

use App\Models\PriceList;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Facades\Gate;

/** Deactivating a list moves its customers to base prices. */
final class UpdatePriceList
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function handle(int $listId, string $name, bool $active, User $actor): PriceList
    {
        Gate::forUser($actor)->authorize('manage', PriceList::class);

        return CatalogWrite::run('name', 'Another price list has this name.', function () use ($listId, $name, $active, $actor): PriceList {
            $list = PriceList::query()->lockForUpdate()->findOrFail($listId);
            $before = $list->attributesToArray();
            $list->forceFill(['name' => $name, 'is_active' => $active])->save();
            $this->audit->record('price_list.updated', $list, $actor, $before, $list->attributesToArray());

            return $list;
        });
    }
}
