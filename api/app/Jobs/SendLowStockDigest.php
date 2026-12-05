<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Auth\Role;
use App\Mail\LowStockDigest;
use App\Models\User;
use App\Support\Stock\LowStock;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;

/**
 * The morning email of what has fallen below its reorder point. Admins get every warehouse;
 * warehouse staff get their own. Each email is queued on its own, so a failed send is
 * retried for that person alone. Nobody gets an email when nothing is low.
 */
final class SendLowStockDigest implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    /** One digest at a time: a second run while the first is queued is dropped. */
    public int $uniqueFor = 3600;

    public function handle(LowStock $stock): void
    {
        $warehouses = $stock->byWarehouse();

        if ($warehouses === []) {
            return;
        }

        $active = User::query()->where('is_active', true)->orderBy('id');

        foreach ((clone $active)->where('role', Role::Admin)->get() as $admin) {
            Mail::to($admin)->queue(new LowStockDigest($warehouses));
        }

        $staff = (clone $active)->where('role', Role::Warehouse)
            ->whereIn('warehouse_id', array_column($warehouses, 'id'))->get()->groupBy('warehouse_id');

        foreach ($warehouses as $warehouse) {
            foreach ($staff->get($warehouse['id'], []) as $user) {
                Mail::to($user)->queue(new LowStockDigest([$warehouse]));
            }
        }
    }
}
