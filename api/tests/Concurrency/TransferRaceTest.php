<?php

declare(strict_types=1);

use App\Actions\Catalog\CreateProduct;
use App\Actions\Catalog\CreateWarehouse;
use App\Actions\Orders\CreateDraftOrder;
use App\Actions\Stock\ReceiveStock;
use App\Actions\Transfers\CreateTransfer;
use App\Actions\Transfers\ShipTransfer;
use App\Auth\Role;
use App\Models\Customer;
use App\Models\Product;
use App\Models\StockTransfer;
use App\Models\User;
use App\Support\Stock\StockReconciler;
use Illuminate\Support\Facades\DB;
use Tests\Concurrency\Parallel;

beforeEach(function () {
    $this->admin = User::factory()->create(['role' => Role::Admin]);
    $this->main = app(CreateWarehouse::class)->handle(['code' => 'main', 'name' => 'Main'], $this->admin);
    $this->south = app(CreateWarehouse::class)->handle(['code' => 'south', 'name' => 'South'], $this->admin);
    $this->sender = User::factory()->create(['role' => Role::Warehouse, 'warehouse_id' => $this->main->id]);
    $this->receiver = User::factory()->create(['role' => Role::Warehouse, 'warehouse_id' => $this->south->id]);
    $this->rep = User::factory()->create(['role' => Role::SalesRep]);
    $this->product = fn (int $qty): Product => tap(app(CreateProduct::class)->handle(Product::factory()->raw(), $this->admin), fn (Product $p) => app(ReceiveStock::class)->handle($this->main->id, [$p->id => $qty], $this->sender));
    $this->transfer = fn (array $lines): StockTransfer => app(CreateTransfer::class)->handle($this->main->id, $this->south->id, $lines, $this->admin);
    $this->level = fn (Product $p, string $column = 'on_hand'): array => DB::table('stock_levels')->where('product_id', $p->id)->orderBy('warehouse_id')->pluck($column)->map(fn ($v) => (int) $v)->all();
    $this->race = fn (array $jobs): array => array_count_values(Parallel::run($jobs));
});

afterEach(fn () => expect(app(StockReconciler::class)->drift())->toBe([]));

it('ships a transfer once when 10 people try', function () {
    $p = ($this->product)(50);
    $t = ($this->transfer)([$p->id => 20]);

    expect(($this->race)(array_fill(0, 10, ['act', ['Transfers\\ShipTransfer', $t->id, $this->sender->id]])))->toEqual(['ok' => 1, 'InvalidTransition' => 9])
        ->and(($this->level)($p))->toBe([30, 0]);
});

it('receives a transfer once when 10 people try', function () {
    $p = ($this->product)(50);
    $t = ($this->transfer)([$p->id => 20]);
    app(ShipTransfer::class)->handle($t->id, $this->sender);

    expect(($this->race)(array_fill(0, 10, ['act', ['Transfers\\ReceiveTransfer', $t->id, $this->receiver->id, [$p->id => 20], []]])))->toEqual(['ok' => 1, 'InvalidTransition' => 9])
        ->and(($this->level)($p))->toBe([30, 20]);
});

it('either ships or cancels a transfer, never both', function () {
    // Cancelling locks no stock, so only the transfer's own lock keeps these two apart. Without it this
    // fails on MySQL, PostgreSQL and SQL Server; MariaDB 11.6+ refuses the stale write itself (error 1020).
    foreach (range(1, 4) as $round) {
        $p = ($this->product)(50);
        $t = ($this->transfer)([$p->id => 20]);
        $jobs = [];
        foreach (range(1, 4) as $_) {
            array_push($jobs, ['act', ['Transfers\\ShipTransfer', $t->id, $this->sender->id]], ['act', ['Transfers\\CancelTransfer', $t->id, $this->admin->id, 'race']]);
        }

        expect(($this->race)($jobs))->toEqual(['ok' => 1, 'InvalidTransition' => 7]);
        $shipped = $t->refresh()->status->value === 'in_transit';
        expect(($this->level)($p))->toBe($shipped ? [30, 0] : [50, 0]);
    }
});

it('gives the last units to either the transfer or the order, never both', function () {
    foreach (range(1, 6) as $round) {
        $p = ($this->product)(5);
        $t = ($this->transfer)([$p->id => 5]);
        $order = app(CreateDraftOrder::class)->handle(Customer::factory()->create(['sales_rep_id' => $this->rep->id])->id, [$p->id => 5], $this->rep);
        $jobs = [['act', ['Transfers\\ShipTransfer', $t->id, $this->sender->id]], ['submit', [$order->id, 1, $this->rep->id]]];

        expect(($this->race)($round % 2 === 0 ? $jobs : array_reverse($jobs)))->toEqual(['ok' => 1, 'InsufficientStock' => 1]);
        $shipped = $t->refresh()->status->value === 'in_transit';
        expect(($this->level)($p))->toBe($shipped ? [0, 0] : [5, 0])
            ->and(($this->level)($p, 'reserved'))->toBe($shipped ? [0, 0] : [5, 0]);
    }
});
