<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Actions\Returns\RecordReturn;
use App\Actions\Returns\RejectReturn;
use App\Domain\Orders\OrderStatus;
use App\Models\Order;
use App\Models\OrderReturn;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Three returns of goods the main warehouse shipped: one rejected, two waiting for the
 * sales manager. None is approved, so the seeded stock stays as the history left it.
 * Made by the actions, all at once or not at all, and only while there are none.
 */
class DemoReturnSeeder extends Seeder
{
    use DemoOnly;

    public function run(): void
    {
        $this->demoPassword();

        if (OrderReturn::query()->exists()) {
            return;
        }

        $login = fn (string $name): User => User::query()->where('email', $name.'@suki.test')->sole();
        [$picker, $manager] = [$login('warehouse'), $login('sales_manager')];
        $today = now()->startOfDay();
        // Invoiced a while ago, so each return comes after its order shipped.
        $orders = Order::query()->where('warehouse_id', $picker->warehouse_id)->where('status', OrderStatus::Invoiced)
            ->where('shipped_at', '<', $today->copy()->subDays(8))->orderByDesc('shipped_at')->orderByDesc('id')->limit(3)->with('lines')->get();
        if ($orders->count() < 3) {
            return;
        }
        [$newest, $middle, $oldest] = $orders->all();
        $clock = Carbon::getTestNow();

        try {
            DB::transaction(function () use ($newest, $middle, $oldest, $picker, $manager, $today): void {
                $at = fn (int $daysAgo, int $hour) => Carbon::setTestNow($today->copy()->subDays($daysAgo)->setTime($hour, 0));
                $back = function (Order $order, string $reason) use ($picker): OrderReturn {
                    $line = $order->lines->sortBy('id')->firstOrFail();

                    return app(RecordReturn::class)->handle($order->id, [$line->product_id => min(2, $line->qty)], $reason, $picker);
                };

                $at(6, 10);
                $rejected = $back($oldest, 'Customer says the seals were broken');
                $at(5, 14);
                app(RejectReturn::class)->handle($rejected->id, 'Seals were intact on inspection', $manager);

                $at(2, 11);
                $back($middle, 'Wrong variant delivered');
                $at(0, 9);
                $back($newest, 'Damaged in transit');
            }, attempts: 3);
        } finally {
            Carbon::setTestNow($clock);
        }
    }
}
