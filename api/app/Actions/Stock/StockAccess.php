<?php

declare(strict_types=1);

namespace App\Actions\Stock;

use App\Auth\Role;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** Checks shared by the stock actions. Scope comes first: another warehouse looks missing. */
final class StockAccess
{
    public const int MAX_QTY = 1_000_000;

    /** @param string $ability a method of StockMovementPolicy */
    public function check(User $actor, string $ability, int $warehouseId): Warehouse
    {
        if ($actor->warehouse_id !== null && $actor->warehouse_id !== $warehouseId) {
            throw (new ModelNotFoundException)->setModel(Warehouse::class, [$warehouseId]);
        }

        if ($actor->role === Role::Customer) {
            throw (new ModelNotFoundException)->setModel(Warehouse::class, [$warehouseId]);
        }

        $warehouse = Warehouse::query()->findOrFail($warehouseId);
        Gate::forUser($actor)->authorize($ability, StockMovement::class);

        return $warehouse;
    }

    /** @param array<int, int> $lines productId => qty */
    public function checkLines(array $lines, int $min): void
    {
        if ($lines === []) {
            throw ValidationException::withMessages(['lines' => 'At least one line is required.']);
        }

        foreach ($lines as $productId => $qty) {
            if ($qty < $min || $qty > self::MAX_QTY) {
                throw ValidationException::withMessages(['lines' => "Product {$productId}: the quantity must be between {$min} and ".self::MAX_QTY.'.']);
            }
        }
    }

    /** @return Builder<StockMovement> */
    public function visible(User $actor): Builder
    {
        return match ($actor->role) {
            Role::Customer => StockMovement::query()->whereRaw('1 = 0'),
            Role::Warehouse => StockMovement::query()->where('warehouse_id', $actor->warehouse_id),
            default => StockMovement::query(),
        };
    }

    public function reason(string $reason): string
    {
        $reason = trim($reason);

        if ($reason === '' || mb_strlen($reason) > 255) {
            throw ValidationException::withMessages(['reason' => 'A reason of up to 255 characters is required.']);
        }

        return $reason;
    }
}
