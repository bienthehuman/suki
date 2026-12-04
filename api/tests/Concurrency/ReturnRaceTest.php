<?php

declare(strict_types=1);

use App\Actions\Catalog\CreateProduct;
use App\Actions\Catalog\CreateWarehouse;
use App\Actions\Returns\RecordReturn;
use App\Auth\Role;
use App\Domain\Money;
use App\Domain\Orders\OrderStatus;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderLine;
use App\Models\Product;
use App\Models\User;
use App\Support\Stock\StockReconciler;
use Illuminate\Support\Facades\DB;
use Tests\Concurrency\Parallel;

beforeEach(function () {
    $this->admin = User::factory()->create(['role' => Role::Admin]);
    $this->main = app(CreateWarehouse::class)->handle(['code' => 'main', 'name' => 'Main'], $this->admin);
    $this->picker = User::factory()->create(['role' => Role::Warehouse, 'warehouse_id' => $this->main->id]);
    $this->manager = User::factory()->create(['role' => Role::SalesManager]);
    $this->product = app(CreateProduct::class)->handle([...Product::factory()->raw(), 'base_price' => Money::centavos(1_000)], $this->admin);
    $this->shipped = function (int $qty): Order {
        $order = Order::factory()->create(['customer_id' => Customer::factory()->create()->id, 'warehouse_id' => $this->main->id]);
        OrderLine::factory()->create(['order_id' => $order->id, 'product_id' => $this->product->id, 'qty' => $qty]);
        $order->forceFill(['status' => OrderStatus::Shipped, 'shipped_at' => now()])->save();

        return $order;
    };
    $this->onHand = fn (): int => (int) DB::table('stock_levels')->where('product_id', $this->product->id)->value('on_hand');
    $this->race = fn (array $jobs): array => array_count_values(Parallel::run($jobs));
});

afterEach(fn () => expect(app(StockReconciler::class)->drift())->toBe([]));

it('lets only one of two returns take the same shipped units', function () {
    // The order's row lock keeps the second return from reading the units as still free. Without it this
    // fails on MySQL, whose snapshot predates the wait. On the others NextNumber's lock already makes the
    // returns take turns, and it comes before the read; the order lock doesn't count on that.
    foreach (range(1, 4) as $round) {
        $order = ($this->shipped)(10);
        $jobs = array_fill(0, 4, ['act', ['Returns\\RecordReturn', $order->id, $this->picker->id, [$this->product->id => 6], 'Wet sacks']]);

        expect(($this->race)($jobs))->toEqual(['ok' => 1, "ValidationException: Product {$this->product->id}: 4 of the 10 shipped can still come back." => 3])
            ->and((int) DB::table('order_return_lines')->join('order_returns', 'order_returns.id', '=', 'order_return_lines.order_return_id')->where('order_id', $order->id)->sum('qty'))->toBe(6);
    }
});

it('decides a return once: approved or rejected, and the goods go back at most once', function () {
    // Rejecting locks no stock, so only the return's own lock keeps the two apart. Without it this
    // fails on MySQL, PostgreSQL and SQL Server; MariaDB 11.6+ refuses the stale write itself (error 1020).
    foreach (range(1, 4) as $round) {
        $before = ($this->onHand)();
        $return = app(RecordReturn::class)->handle(($this->shipped)(5)->id, [$this->product->id => 5], 'Wet sacks', $this->picker);
        $jobs = [];
        foreach (range(1, 4) as $_) {
            array_push($jobs, ['act', ['Returns\\ApproveReturn', $return->id, $this->manager->id]], ['act', ['Returns\\RejectReturn', $return->id, $this->manager->id, 'race']]);
        }

        expect(($this->race)($jobs))->toEqual(['ok' => 1, 'InvalidTransition' => 7]);
        $approved = $return->refresh()->status->value === 'approved';
        expect(($this->onHand)())->toBe($approved ? $before + 5 : $before);
    }
});
