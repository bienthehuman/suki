<?php

declare(strict_types=1);

namespace App\Actions\Catalog;

use App\Actions\Stock\EnsureStockLevels;
use App\Auth\Permission;
use App\Models\User;
use App\Models\Warehouse;
use App\Support\Audit\AuditLogger;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

final class CreateWarehouse
{
    public function __construct(private readonly EnsureStockLevels $levels, private readonly AuditLogger $audit) {}

    /** @param array{code: string, name: string} $data */
    public function handle(array $data, User $actor): Warehouse
    {
        if (! $actor->hasPermission(Permission::CatalogManage)) {
            throw new AuthorizationException;
        }

        return DB::transaction(function () use ($data, $actor): Warehouse {
            $this->levels->lock();
            $warehouse = Warehouse::query()->create($data)->refresh();
            $this->levels->forWarehouse($warehouse);
            $this->audit->record('warehouse.created', $warehouse, $actor, after: $warehouse->attributesToArray());

            return $warehouse;
        }, attempts: 3);
    }
}
