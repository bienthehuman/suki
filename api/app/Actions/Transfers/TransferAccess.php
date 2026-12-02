<?php

declare(strict_types=1);

namespace App\Actions\Transfers;

use App\Auth\Role;
use App\Domain\Orders\InvalidTransition;
use App\Domain\Transfers\TransferStatus;
use App\Domain\Transfers\TransferTransitions;
use App\Models\StockTransfer;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;

/** Who sees which transfer (docs/RBAC.md): admins all, warehouse staff those leaving or reaching their warehouse. Outside that, a transfer looks missing. */
final class TransferAccess
{
    /** @param string $ability a method of StockTransferPolicy */
    public function find(User $actor, int $transferId, string $ability): StockTransfer
    {
        $transfer = $this->visible($actor)->findOrFail($transferId);
        Gate::forUser($actor)->authorize($ability, $transfer);

        return $transfer;
    }

    /** @return Builder<StockTransfer> */
    public function visible(User $actor): Builder
    {
        $transfers = StockTransfer::query();

        return match ($actor->role) {
            Role::Admin => $transfers,
            Role::Warehouse => $transfers->where(fn (Builder $q) => $q->where('from_warehouse_id', $actor->warehouse_id)->orWhere('to_warehouse_id', $actor->warehouse_id)),
            default => $transfers->whereRaw('1 = 0'),
        };
    }

    /** Locks the transfer, last in the lock order, and checks the move against the table. */
    public function lockFor(int $transferId, TransferStatus $to, string $action): StockTransfer
    {
        $transfer = StockTransfer::query()->lockForUpdate()->findOrFail($transferId);

        if (! TransferTransitions::allows($transfer->status, $to, $action)) {
            throw new InvalidTransition("A transfer that is {$transfer->status->value} can't be moved to {$to->value}.", ['status' => $transfer->status->value]);
        }

        return $transfer;
    }

    /** @return array<int, int> productId => qty, read before any lock */
    public function lines(StockTransfer $transfer): array
    {
        /** @var array<int, int> */
        return $transfer->lines()->orderBy('product_id')->pluck('qty', 'product_id')->map(fn (mixed $qty): int => is_numeric($qty) ? (int) $qty : 0)->all();
    }
}
