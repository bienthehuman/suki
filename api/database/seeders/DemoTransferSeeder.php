<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Actions\Transfers\CreateTransfer;
use App\Actions\Transfers\ReceiveTransfer;
use App\Actions\Transfers\ShipTransfer;
use App\Models\Product;
use App\Models\StockTransfer;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Three transfers between the demo warehouses, one in each state worth showing:
 * received with a shortfall, in transit, and open. Made by the actions, all at once
 * or not at all, and only while there are none.
 */
class DemoTransferSeeder extends Seeder
{
    use DemoOnly;

    public function run(): void
    {
        $this->demoPassword();

        if (StockTransfer::query()->exists()) {
            return;
        }

        $login = fn (string $name): User => User::query()->where('email', $name.'@suki.test')->sole();
        [$admin, $main, $south] = [$login('admin'), $login('warehouse'), $login('warehouse2')];
        $mainId = (int) $main->warehouse_id;
        $southId = (int) $south->warehouse_id;
        // Products both warehouses hold plenty of, so every step succeeds whatever the history left.
        $products = [];
        foreach (DemoCatalogSeeder::products() as $i => [$data, $stock]) {
            if ($stock >= 100 && DemoCatalogSeeder::southQty($i + 1, $stock) >= 40) {
                $products[] = $data['sku'];
            }
        }
        $ids = Product::query()->whereIn('sku', array_slice($products, 0, 5))->orderBy('sku')->pluck('id')->map(fn (mixed $id): int => is_numeric($id) ? (int) $id : 0)->all();
        [$a, $b, $c, $d, $e] = $ids;
        $clock = Carbon::getTestNow();

        try {
            DB::transaction(function () use ($admin, $main, $south, $mainId, $southId, $a, $b, $c, $d, $e): void {
                $today = now()->startOfDay();
                $at = fn (int $daysAgo) => Carbon::setTestNow($today->copy()->subDays($daysAgo)->setTime(9, 0));

                $at(5);
                $received = app(CreateTransfer::class)->handle($mainId, $southId, [$a => 12, $b => 6], $admin);
                $at(4);
                app(ShipTransfer::class)->handle($received->id, $main);
                $at(3);
                app(ReceiveTransfer::class)->handle($received->id, [$a => 11, $b => 6], [$a => 'One sack torn in the truck'], $south);

                $at(2);
                $moving = app(CreateTransfer::class)->handle($southId, $mainId, [$c => 8, $d => 4], $admin);
                $at(1);
                app(ShipTransfer::class)->handle($moving->id, $south);

                Carbon::setTestNow($today->copy()->setTime(9, 0));
                app(CreateTransfer::class)->handle($mainId, $southId, [$e => 10], $admin);
            }, attempts: 3);
        } finally {
            Carbon::setTestNow($clock);
        }
    }
}
