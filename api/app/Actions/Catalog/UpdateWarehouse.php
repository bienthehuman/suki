<?php

declare(strict_types=1);

namespace App\Actions\Catalog;

use App\Actions\Stock\EnsureStockLevels;
use App\Models\User;
use App\Models\Warehouse;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Renames or deactivates a warehouse. An inactive warehouse takes no new orders;
 * work already there carries on, and its customers' new orders go to the first
 * active warehouse (HomeWarehouse). One warehouse always stays active.
 */
final class UpdateWarehouse
{
    public function __construct(private readonly EnsureStockLevels $levels, private readonly AuditLogger $audit) {}

    /** @param array{code: string, name: string, is_active: bool} $data */
    public function handle(int $warehouseId, array $data, User $actor): Warehouse
    {
        Gate::forUser($actor)->authorize('update', Warehouse::class);

        return CatalogWrite::run('code', 'Another warehouse has this code.', function () use ($warehouseId, $data, $actor): Warehouse {
            $this->levels->lock(); // the catalog mutex: two admins can't each deactivate one of the last two
            $warehouse = Warehouse::query()->lockForUpdate()->findOrFail($warehouseId);

            if (! $data['is_active'] && ! Warehouse::query()->whereKeyNot($warehouse->id)->where('is_active', true)->exists()) {
                throw ValidationException::withMessages(['is_active' => 'At least one warehouse must stay active.']);
            }

            $before = $warehouse->attributesToArray();
            $warehouse->forceFill($data)->save();
            $this->audit->record('warehouse.updated', $warehouse, $actor, $before, $warehouse->attributesToArray());

            return $warehouse;
        });
    }
}
