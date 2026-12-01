<?php

declare(strict_types=1);

use App\Actions\Catalog\CreateProduct;
use App\Actions\Catalog\CreateWarehouse;
use App\Actions\Stock\ReceiveStock;
use App\Actions\Stock\ReleaseStock;
use App\Actions\Stock\ReserveStock;
use App\Auth\Role;
use App\Models\Customer;
use App\Models\Product;
use App\Models\User;
use App\Support\Stock\StockReconciler;
use Illuminate\Support\Facades\DB;
use Tests\Concurrency\Parallel;

beforeEach(function () {
    $this->admin = User::factory()->create();
    $this->wh = app(CreateWarehouse::class)->handle(['code' => 'w1', 'name' => 'One'], $this->admin);
    $this->picker = User::factory()->create(['role' => Role::Warehouse, 'warehouse_id' => $this->wh->id]);
    $this->customer = Customer::factory()->create();
    $this->product = fn (int $qty): Product => tap(app(CreateProduct::class)->handle(Product::factory()->raw(), $this->admin), fn (Product $p) => app(ReceiveStock::class)->handle($this->wh->id, [$p->id => $qty], $this->picker));
    $this->reserved = fn (Product $p): int => (int) DB::table('stock_levels')->where('product_id', $p->id)->value('reserved');
    $this->ordered = fn (): int => (int) DB::table('order_lines')->sum('qty');
    $this->drift = fn (): array => app(StockReconciler::class)->drift();

    /** 20 processes, each ordering 1 unit. Returns how many ended each way. */
    $this->race = function (string $scenario, Product $p, array $before = []): array {
        $jobs = array_map(fn (int $i): array => [$scenario, [...$before, "SO-{$i}", $this->wh->id, $scenario === 'order' ? [[$p->id, 1]] : $p->id, $this->customer->id, $this->admin->id]], range(1, 20));
        $kinds = array_map(fn (string $o): string => match (true) {
            str_contains($o, 'stock_levels_quantities_check') => 'CHECK violation',
            str_contains($o, 'General error: 1020') => 'error 1020',
            default => $o,
        }, Parallel::run($jobs));
        $outcomes = array_count_values($kinds);

        if (getenv('RACE_REPORT')) {
            fwrite(STDERR, sprintf("\n[race] %-8s %-28s outcomes=%s stock=5 ordered=%d reserved=%d\n", DB::connection()->getDriverName(), implode(' ', [$scenario, ...$before]), json_encode($outcomes), ($this->ordered)(), ($this->reserved)($p)));
        }

        return $outcomes;
    };
});

it('T1: reserves exactly the last 5 units under 20 parallel orders', function () {
    $p = ($this->product)(5);
    $outcomes = ($this->race)('order', $p);

    expect($outcomes)->toEqual(['ok' => 5, 'InsufficientStock' => 15])
        ->and(($this->reserved)($p))->toBe(5)->and(($this->ordered)())->toBe(5)->and(($this->drift)())->toBe([]);
});

it('T1: shows the naive version overselling, with the CHECK seeing nothing wrong', function (string $check) {
    $p = ($this->product)(5);
    $outcomes = ($this->race)('naiveOrder', $p, ['overwrite', $check]);

    // MariaDB 11.6+ refuses to write over a row that changed since this transaction read it.
    if ($check === 'inside' && config('database.app_connection') === 'mariadb') {
        expect($outcomes['ok'])->toBeLessThanOrEqual(5)->and($outcomes['error 1020'] ?? 0)->toBeGreaterThan(0)->and(($this->drift)())->toBe([]);

        return;
    }

    expect($outcomes['ok'])->toBeGreaterThan(5)->and($outcomes)->not->toHaveKey('CHECK violation')
        ->and(($this->ordered)())->toBe($outcomes['ok'])->and(($this->reserved)($p))->toBeLessThanOrEqual(5)
        ->and(array_column(($this->drift)(), 'problem'))->toBe(['reserved']);
})->with(['before', 'inside']);

it('T1: shows that incrementing without the condition leaves only the CHECK in the way', function () {
    $p = ($this->product)(5);
    $outcomes = ($this->race)('naiveOrder', $p, ['increment', 'before']);

    expect($outcomes['ok'])->toBe(5)->and($outcomes['CHECK violation'] ?? 0)->toBeGreaterThan(0)->and(($this->drift)())->toBe([]);
});

it('never oversells from a transaction with an old snapshot', function () {
    $p = ($this->product)(5);
    $outcomes = ($this->race)('orderWithOldSnapshot', $p);

    // MariaDB refuses the old snapshot (error 1020), and may run out of retries.
    $refused = $outcomes['error 1020'] ?? 0;
    $ok = $outcomes['ok'] ?? 0;
    expect($ok + ($outcomes['InsufficientStock'] ?? 0) + $refused)->toBe(20)
        ->and($ok)->toBeLessThanOrEqual(5)
        ->and(($this->reserved)($p))->toBe($ok)->and(($this->drift)())->toBe([]);

    if (config('database.app_connection') !== 'mariadb') {
        expect($outcomes)->toEqual(['ok' => 5, 'InsufficientStock' => 15]);
    }
});

it('T2: finishes multi-line orders that list the same products in opposite order, with no deadlock', function () {
    $products = array_map(fn (): Product => ($this->product)(1_000), range(1, 4));
    $lines = array_map(fn (Product $p): array => [$p->id, 1], $products);
    $jobs = [];
    foreach (range(1, 8) as $i) {
        // One attempt: a deadlock must fail the test, not be retried out of sight.
        $jobs[] = ['order', ["SO-{$i}", $this->wh->id, $i % 2 ? $lines : array_reverse($lines), $this->customer->id, $this->admin->id, 25, 1]];
    }

    expect(array_count_values(Parallel::run($jobs)))->toBe(['ok' => 8])
        ->and(array_map($this->reserved, $products))->toBe([200, 200, 200, 200])->and(($this->drift)())->toBe([]);
});

it('keeps reservations right when orders and cancellations collide', function () {
    $products = array_map(fn (): Product => ($this->product)(5), range(1, 3));
    $lines = array_map(fn (Product $p): array => [$p->id, 1], $products);
    $jobs = array_map(fn (int $i): array => ['orderAndCancel', ["SO-{$i}", $this->wh->id, $i % 2 ? $lines : array_reverse($lines), $this->customer->id, $this->admin->id, 25]], range(1, 8));

    expect(array_count_values(Parallel::run($jobs)))->toBe(['ok' => 8])
        ->and(array_map($this->reserved, $products))->toBe([0, 0, 0])->and(($this->ordered)())->toBeGreaterThan(0)->and(($this->drift)())->toBe([]);
});

it('never takes reserved stock when orders and adjustments collide', function () {
    $p = ($this->product)(20);
    $jobs = [];
    foreach (range(1, 16) as $i) {
        $jobs[] = $i % 2 ? ['order', ["SO-{$i}", $this->wh->id, [[$p->id, 2]], $this->customer->id, $this->admin->id]] : ['adjust', [$this->wh->id, $p->id, -2, $this->admin->id]];
    }

    // 32 units wanted, 20 there: exactly 10 jobs of 2 units can win.
    expect(array_count_values(Parallel::run($jobs)))->toEqual(['ok' => 10, 'InsufficientStock' => 6])->and(($this->drift)())->toBe([]);
});

it('refuses to reserve or release outside a transaction', function (string $action) {
    $p = ($this->product)(5);

    expect(fn () => app($action)->handle($this->wh->id, [$p->id => 1]))->toThrow(LogicException::class, 'inside the transaction')
        ->and(($this->reserved)($p))->toBe(0);
})->with([ReserveStock::class, ReleaseStock::class]);
