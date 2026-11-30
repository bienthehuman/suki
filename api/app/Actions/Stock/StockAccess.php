<?php

declare(strict_types=1);

namespace App\Actions\Stock;

use App\Auth\Permission;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;

/** Checks shared by the stock actions. Scope comes first: another warehouse looks missing. */
final class StockAccess
{
    public const int MAX_QTY = 1_000_000;

    public function check(User $actor, Permission $permission, int $warehouseId): Warehouse
    {
        if ($actor->warehouse_id !== null && $actor->warehouse_id !== $warehouseId) {
            throw (new ModelNotFoundException)->setModel(Warehouse::class, [$warehouseId]);
        }

        $warehouse = Warehouse::query()->findOrFail($warehouseId);

        if (! $actor->hasPermission($permission)) {
            throw new AuthorizationException;
        }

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

    public function reason(string $reason): string
    {
        $reason = trim($reason);

        if ($reason === '' || mb_strlen($reason) > 255) {
            throw ValidationException::withMessages(['reason' => 'A reason of up to 255 characters is required.']);
        }

        return $reason;
    }
}
