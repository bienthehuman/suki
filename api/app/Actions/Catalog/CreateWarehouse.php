<?php

declare(strict_types=1);

namespace App\Actions\Catalog;

use App\Actions\Stock\EnsureStockLevels;
use App\Models\Product;
use App\Models\User;
use App\Models\Warehouse;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class CreateWarehouse
{
    public function __construct(private readonly EnsureStockLevels $levels, private readonly AuditLogger $audit) {}

    /** @param array{code: string, name: string} $data */
    public function handle(array $data, User $actor): Warehouse
    {
        Gate::forUser($actor)->authorize('create', Product::class); // the catalog permission covers both

        return DB::transaction(function () use ($data, $actor): Warehouse {
            $this->levels->lock();
            $warehouse = Warehouse::query()->create($data)->refresh();
            $this->levels->forWarehouse($warehouse);
            $this->audit->record('warehouse.created', $warehouse, $actor, after: $warehouse->attributesToArray());

            return $warehouse;
        }, attempts: 3);
    }
}
