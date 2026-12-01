<?php

declare(strict_types=1);

use App\Actions\Catalog\CreateProduct;
use App\Actions\Catalog\CreateWarehouse;
use App\Actions\Stock\ReceiveStock;
use App\Auth\Role;
use App\Models\Product;
use App\Models\User;
use App\Support\Stock\StockReconciler;
use Illuminate\Support\Facades\DB;
use Tests\Concurrency\Parallel;

beforeEach(function () {
    $this->admin = User::factory()->create();
    $this->wh = app(CreateWarehouse::class)->handle(['code' => 'w1', 'name' => 'One'], $this->admin);
    $this->picker = User::factory()->create(['role' => Role::Warehouse, 'warehouse_id' => $this->wh->id]);
    $this->product = fn (int $qty = 0): Product => tap(app(CreateProduct::class)->handle(Product::factory()->raw(), $this->admin), fn (Product $p) => $qty && app(ReceiveStock::class)->handle($this->wh->id, [$p->id => $qty], $this->picker));
    $this->onHand = fn (Product $p) => (int) DB::table('stock_levels')->where('product_id', $p->id)->value('on_hand');
});

afterEach(fn () => expect(app(StockReconciler::class)->drift())->toBe([]));

it('loses no update when 20 processes receive the same product', function () {
    $p = ($this->product)();
    $outcomes = Parallel::run(array_fill(0, 20, ['receive', [$this->wh->id, [[$p->id, 1]], $this->picker->id, 5]]));

    expect(array_unique($outcomes))->toBe(['ok'])->and(($this->onHand)($p))->toBe(100);
});

it('lets exactly 5 of 20 processes take the last 5 units', function () {
    $p = ($this->product)(5);
    $outcomes = array_count_values(Parallel::run(array_fill(0, 20, ['adjust', [$this->wh->id, $p->id, -1, $this->admin->id]])));

    expect($outcomes)->toEqualCanonicalizing(['ok' => 5, 'InsufficientStock' => 15])->and($outcomes['ok'])->toBe(5)->and(($this->onHand)($p))->toBe(0);
});

it('reverses a movement once when 10 processes try', function (string $scenario) {
    $p = ($this->product)(50);
    ($this->product)(0);
    app(ReceiveStock::class)->handle($this->wh->id, [$p->id => 1_000], $this->picker);
    $movement = (int) DB::table('stock_movements')->where('qty', 50)->value('id');
    $outcomes = array_count_values(Parallel::run(array_fill(0, 10, [$scenario, [$movement, $this->admin->id]])));

    expect($outcomes['ok'])->toBe(1)->and($outcomes['AlreadyReversed'])->toBe(9)->and(($this->onHand)($p))->toBe(1_000);
})->with(['reverse', 'reverseWithOldSnapshot']);

it('does not deadlock when processes lock the same products in opposite order', function () {
    [$a, $b, $c] = [($this->product)(), ($this->product)(), ($this->product)()];
    $forward = [[$a->id, 1], [$b->id, 1], [$c->id, 1]];
    $jobs = [];
    foreach (range(1, 8) as $i) {
        $jobs[] = ['receive', [$this->wh->id, $i % 2 ? $forward : array_reverse($forward), $this->picker->id, 10]];
    }

    expect(array_unique(Parallel::run($jobs)))->toBe(['ok'])->and(($this->onHand)($a))->toBe(80)->and(($this->onHand)($c))->toBe(80);
});

it('keeps the ledger right when counts and receipts collide', function () {
    $p = ($this->product)(10);
    $jobs = [];
    foreach (range(1, 12) as $i) {
        $jobs[] = $i % 2 ? ['count', [$this->wh->id, $p->id, 10 + $i, $this->picker->id]] : ['receive', [$this->wh->id, [[$p->id, 1]], $this->picker->id, 3]];
    }

    expect(array_unique(Parallel::run($jobs)))->toBe(['ok']);
});

it('creates every stock row when products and warehouses are created at once', function () {
    $jobs = [];
    foreach (range(1, 6) as $i) {
        array_push($jobs, ['product', [$i, $this->admin->id]], ['warehouse', [$i, $this->admin->id]]);
    }

    expect(array_unique(Parallel::run($jobs)))->toBe(['ok'])->and(DB::table('stock_levels')->count())->toBe(6 * 7);
});

it('reports no false drift while stock is moving', function () {
    $p = ($this->product)(10);
    $jobs = array_fill(0, 6, ['receive', [$this->wh->id, [[$p->id, 1]], $this->picker->id, 15]]);
    $jobs[] = ['reconcile', [20]];
    $jobs[] = ['reconcile', [20]];

    expect(array_unique(Parallel::run($jobs)))->toBe(['ok']);
});
