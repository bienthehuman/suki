<?php

declare(strict_types=1);

namespace App\Actions\Catalog;

use App\Models\PriceList;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Facades\Gate;

final class CreatePriceList
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function handle(string $name, User $actor): PriceList
    {
        Gate::forUser($actor)->authorize('manage', PriceList::class);

        return CatalogWrite::run('name', 'Another price list has this name.', function () use ($name, $actor): PriceList {
            $list = PriceList::query()->create(['name' => $name])->refresh();
            $this->audit->record('price_list.created', $list, $actor, after: $list->attributesToArray());

            return $list;
        });
    }
}
