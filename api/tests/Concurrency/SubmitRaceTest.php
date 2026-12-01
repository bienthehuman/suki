<?php

declare(strict_types=1);

use App\Actions\Catalog\CreateProduct;
use App\Actions\Catalog\CreateWarehouse;
use App\Actions\Orders\CreateDraftOrder;
use App\Actions\Stock\ReceiveStock;
use App\Auth\Role;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Support\Numbers\NextNumber;
use App\Support\Stock\StockReconciler;
use Illuminate\Support\Facades\DB;
use Tests\Concurrency\Parallel;

beforeEach(function () {
    $this->admin = User::factory()->create();
    $this->wh = app(CreateWarehouse::class)->handle(['code' => 'w1', 'name' => 'One'], $this->admin);
    $this->picker = User::factory()->create(['role' => Role::Warehouse, 'warehouse_id' => $this->wh->id]);
    $this->rep = User::factory()->create(['role' => Role::SalesRep]);
    $this->customer = fn (): Customer => Customer::factory()->create(['sales_rep_id' => $this->rep->id]);
    $this->product = fn (int $qty): Product => tap(app(CreateProduct::class)->handle(Product::factory()->raw(), $this->admin), fn (Product $p) => app(ReceiveStock::class)->handle($this->wh->id, [$p->id => $qty], $this->picker));
    $this->draft = fn (array $lines, ?Customer $c = null): Order => app(CreateDraftOrder::class)->handle(($c ?? ($this->customer)())->id, $lines, $this->rep);
    $this->reserved = fn (Product $p): int => (int) DB::table('stock_levels')->where('product_id', $p->id)->value('reserved');
});

afterEach(fn () => expect(app(StockReconciler::class)->drift())->toBe([]));

it('T1: answers 409 to all but 5 of 20 parallel HTTP submits for the last 5 units', function () {
    $p = ($this->product)(5);
    $token = $this->rep->createToken('race')->plainTextToken;
    $jobs = array_map(fn (): array => ['submitOverHttp', [($this->draft)([$p->id => 1])->id, 1, $token]], range(1, 20));

    expect(array_count_values(Parallel::run($jobs)))->toEqual(['200 approved' => 5, '409 insufficient-stock' => 15])
        ->and(($this->reserved)($p))->toBe(5)->and(DB::table('pick_lists')->count())->toBe(5);
});

it('submits a draft once when 10 people try, even for the last units', function () {
    $p = ($this->product)(1);
    $order = ($this->draft)([$p->id => 1]);

    expect(array_count_values(Parallel::run(array_fill(0, 10, ['submit', [$order->id, 1, $this->rep->id]]))))
        ->toEqual(['ok' => 1, 'InvalidTransition' => 9])
        ->and(($this->reserved)($p))->toBe(1)->and(DB::table('pick_lists')->count())->toBe(1);
});

it('lets one of two editors win, and submits only the lines that were seen', function () {
    [$a, $b] = [($this->product)(100), ($this->product)(100)];
    $order = ($this->draft)([$a->id => 1]);
    $jobs = [];
    foreach (range(1, 8) as $i) {
        $jobs[] = $i % 2 ? ['replaceLines', [$order->id, 1, $b->id, $i, $this->rep->id]] : ['submit', [$order->id, 1, $this->rep->id]];
    }
    $outcomes = array_count_values(Parallel::run($jobs));
    $order->refresh();

    expect($outcomes['ok'])->toBe(1)->and(array_diff(array_keys($outcomes), ['ok', 'StaleDraft', 'InvalidTransition']))->toBe([])
        ->and([$order->status->value, $order->version, ($this->reserved)($a), ($this->reserved)($b)])
        ->toBeIn([['approved', 1, 1, 0], ['draft', 2, 0, 0]]);
});

it('numbers 40 simultaneous drafts with no gap and no repeat, starting the year', function () {
    $p = ($this->product)(1);
    $jobs = array_map(fn (): array => ['draft', [($this->customer)()->id, $p->id, $this->rep->id, 2]], range(1, 20));

    expect(array_count_values(Parallel::run($jobs)))->toBe(['ok' => 20]);
    $numbers = DB::table('orders')->orderBy('number')->pluck('number')->all();
    $year = now('Asia/Manila')->format('Y');
    expect($numbers)->toBe(array_map(fn (int $i): string => sprintf('SO-%s-%06d', $year, $i), range(1, 40)));
});

it('finishes submits, edits and new drafts of different customers side by side', function () {
    $products = array_map(fn (): Product => ($this->product)(1_000), range(1, 4));
    $ids = array_map(fn (Product $p): int => $p->id, $products);
    $jobs = [];
    foreach (range(1, 8) as $i) {
        $c = ($this->customer)();
        $lines = array_fill_keys($i % 2 ? $ids : array_reverse($ids), 1);
        $jobs[] = ['submit', [($this->draft)($lines, $c)->id, 1, $this->rep->id]];
        $jobs[] = ['replaceLines', [($this->draft)($lines, $c)->id, 1, $ids[0], 2, $this->rep->id]];
        $jobs[] = ['draft', [$c->id, $ids[1], $this->rep->id, 3]];
    }

    expect(array_count_values(Parallel::run($jobs)))->toBe(['ok' => 24])->and(array_map($this->reserved, $products))->toBe([8, 8, 8, 8]);
});

it('gives no number outside a transaction', function () {
    app(NextNumber::class)->handle('order');
})->throws(LogicException::class);
