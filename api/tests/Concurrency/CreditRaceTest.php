<?php

declare(strict_types=1);

use App\Actions\Catalog\CreateProduct;
use App\Actions\Catalog\CreateWarehouse;
use App\Actions\Credit\CreditExposure;
use App\Actions\Credit\CustomerTransaction;
use App\Actions\Pricing\PriceOrder;
use App\Actions\Stock\ReceiveStock;
use App\Auth\Role;
use App\Domain\Money;
use App\Domain\Orders\OrderStatus;
use App\Domain\Pricing\Quote;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderLine;
use App\Models\Product;
use App\Models\User;
use App\Support\Stock\StockReconciler;
use Illuminate\Support\Facades\DB;
use Tests\Concurrency\Parallel;

beforeEach(function () {
    $admin = User::factory()->create();
    $wh = app(CreateWarehouse::class)->handle(['code' => 'w1', 'name' => 'One'], $admin);
    $rep = User::factory()->create(['role' => Role::SalesRep]);
    $picker = User::factory()->create(['role' => Role::Warehouse, 'warehouse_id' => $wh->id]);
    // A product for each order: sharing one would let the stock row's lock hide a missing customer lock.
    $product = fn (): Product => tap(app(CreateProduct::class)->handle([...Product::factory()->raw(), 'base_price' => Money::centavos(60_000)], $admin), fn (Product $p) => app(ReceiveStock::class)->handle($wh->id, [$p->id => 1], $picker));

    /** Drafts of one unit (₱600.00) each, submitted at once. Returns how many ended in each status. */
    $this->race = function (array $customers) use ($rep, $wh, $product): array {
        $jobs = array_map(function (Customer $c) use ($rep, $wh, $product): array {
            $c->update(['sales_rep_id' => $rep->id]);
            $p = $product();
            $order = Order::factory()->create(['customer_id' => $c->id, 'warehouse_id' => $wh->id, 'placed_by' => $rep->id]);
            OrderLine::factory()->create(['order_id' => $order->id, 'product_id' => $p->id, 'qty' => 1]);

            return ['submit', [$order->id, 1, $rep->id]];
        }, $customers);

        expect(array_count_values(Parallel::run($jobs)))->toBe(['ok' => count($jobs)])->and(app(StockReconciler::class)->drift())->toBe([]);

        return array_count_values(DB::table('orders')->orderBy('status')->pluck('status')->all());
    };
});

it('T3: approves one of two simultaneous orders that together exceed the limit', function () {
    $c = Customer::factory()->create(['credit_limit' => Money::centavos(100_000)]);

    expect(($this->race)([$c, $c]))->toBe(['approved' => 1, 'pending_approval' => 1])
        ->and(app(CreditExposure::class)->handle($c->id)->centavos)->toBe(120_000);
});

it('T3: approves exactly what fits when 20 orders arrive at once', function () {
    $c = Customer::factory()->create(['credit_limit' => Money::centavos(300_000)]);

    expect(($this->race)(array_fill(0, 20, $c)))->toBe(['approved' => 5, 'pending_approval' => 15]);
});

it('keeps customers apart: each has their own limit', function () {
    $customers = Customer::factory()->count(5)->create(['credit_limit' => Money::centavos(100_000)]);

    expect(($this->race)([...$customers, ...$customers]))->toBe(['approved' => 5, 'pending_approval' => 5]);
});

it('refuses to run inside a transaction that is already open', function () {
    $c = Customer::factory()->create();

    expect(fn () => DB::transaction(fn () => app(CustomerTransaction::class)->run($c->id, fn () => true)))->toThrow(LogicException::class);
});

it('locks the customer before reading anything else', function () {
    $c = Customer::factory()->create();
    DB::enableQueryLog();
    $status = app(CustomerTransaction::class)->run($c->id, fn ($locked) => $locked->customer->id === $c->id ? OrderStatus::Approved : null);
    $first = DB::getQueryLog()[0]['query'];

    expect($status)->toBe(OrderStatus::Approved)->and($first)->toContain('customers')
        ->and(preg_match('/for update|updlock/i', $first))->toBe(1);
});

it('refuses to price outside a transaction', function () {
    $order = Order::factory()->create();

    expect(fn () => app(PriceOrder::class)->handle($order, new Quote($order->id, [], Money::zero())))->toThrow(LogicException::class, 'inside the transaction');
});
