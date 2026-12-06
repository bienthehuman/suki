<?php

declare(strict_types=1);

use App\Actions\Catalog\CreateProduct;
use App\Actions\Catalog\CreateWarehouse;
use App\Actions\Orders\CreateDraftOrder;
use App\Actions\Orders\PackOrder;
use App\Actions\Orders\SubmitOrder;
use App\Actions\PickLists\ClaimPickList;
use App\Actions\PickLists\RecordPick;
use App\Actions\Stock\ReceiveStock;
use App\Auth\Role;
use App\Domain\Money;
use App\Models\Customer;
use App\Models\Order;
use App\Models\PickList;
use App\Models\Product;
use App\Models\User;
use App\Support\Stock\StockReconciler;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Concurrency\Parallel;

beforeEach(function () {
    $this->admin = User::factory()->create();
    $this->manager = User::factory()->create(['role' => Role::SalesManager]);
    $this->rep = User::factory()->create(['role' => Role::SalesRep]);
    $this->wh = app(CreateWarehouse::class)->handle(['code' => 'w1', 'name' => 'One'], $this->admin);
    $this->picker = User::factory()->create(['role' => Role::Warehouse, 'warehouse_id' => $this->wh->id]);
    $this->product = fn (int $qty = 100): Product => tap(app(CreateProduct::class)->handle(Product::factory()->raw(), $this->admin), fn (Product $p) => app(ReceiveStock::class)->handle($this->wh->id, [$p->id => $qty], $this->picker));
    /** An order taken as far as asked: draft, pending_approval, approved, picking (all picked) or packed. */
    $this->order = function (string $status, array $lines): Order {
        $c = Customer::factory()->create(['sales_rep_id' => $this->rep->id, 'credit_limit' => Money::centavos($status === 'pending_approval' ? 0 : 1_000_000_000)]);
        $order = app(CreateDraftOrder::class)->handle($c->id, $lines, $this->rep);
        if ($status === 'draft') {
            return $order;
        }
        app(SubmitOrder::class)->handle($order->id, 1, $this->rep);
        if (in_array($status, ['picking', 'packed'], true)) {
            $list = PickList::query()->where('order_id', $order->id)->sole();
            app(ClaimPickList::class)->handle($list->id, $this->picker);
            foreach ($list->lines as $line) {
                app(RecordPick::class)->handle($list->id, $line->id, $line->orderLine->product->barcode, $line->qty_to_pick, $this->picker);
            }
        }
        if ($status === 'packed') {
            app(PackOrder::class)->handle($order->id, $this->picker);
        }

        return $order->refresh();
    };
    $this->level = fn (Product $p): array => array_map(intval(...), (array) DB::table('stock_levels')->where('product_id', $p->id)->first(['on_hand', 'reserved']));
    $this->race = fn (array $jobs): array => array_count_values(Parallel::run($jobs));
    $this->job = fn (string $action, Order|int $id, User $user, mixed ...$more): array => ['act', [$action, $id instanceof Order ? $id->id : $id, $user->id, ...$more]];
});

afterEach(fn () => expect(app(StockReconciler::class)->drift())->toBe([]));

it('cancels an order once when 10 people try', function (string $status) {
    $p = ($this->product)();
    $other = ($this->order)('approved', [$p->id => 50]); // stock a second release could steal
    $order = ($this->order)($status, [$p->id => 5]);

    expect(($this->race)(array_fill(0, 10, ($this->job)('Orders\\CancelOrder', $order, $this->manager, 'race'))))->toEqual(['ok' => 1, 'InvalidTransition' => 9])
        ->and(($this->level)($p))->toBe(['on_hand' => 100, 'reserved' => 50]);
})->with(['pending_approval', 'approved', 'packed']);

it('ships an order once when 10 people try', function () {
    $p = ($this->product)();
    ($this->order)('approved', [$p->id => 50]);
    $order = ($this->order)('packed', [$p->id => 5]);

    expect(($this->race)(array_fill(0, 10, ($this->job)('Orders\\ShipOrder', $order, $this->picker))))->toEqual(['ok' => 1, 'InvalidTransition' => 9])
        ->and(($this->level)($p))->toBe(['on_hand' => 95, 'reserved' => 50])
        ->and(DB::table('stock_movements')->where('type', 'shipment')->count())->toBe(1);
});

// Test 9, at the same moment: a phone that retries a ship before the first answer. The first
// request ships; the others wait on its key, then get its response.
it('ships once, and answers every retry the same, when 10 copies of one request race', function () {
    $p = ($this->product)();
    $order = ($this->order)('packed', [$p->id => 5]);
    $token = $this->picker->createToken('race')->plainTextToken;
    $key = (string) Str::uuid();

    $outcomes = ($this->race)(array_fill(0, 10, ['shipOverHttp', [$order->id, $token, $key]]));
    $hashes = array_unique(array_map(fn (string $o): string => explode(' ', $o)[2], array_keys($outcomes)));
    $kinds = [];
    foreach ($outcomes as $outcome => $n) {
        $kinds[implode(' ', array_slice(explode(' ', $outcome), 0, 2))] = $n;
    }
    ksort($kinds);

    expect($kinds)->toBe(['200 first' => 1, '200 replayed' => 9])
        ->and($hashes)->toHaveCount(1)
        ->and(($this->level)($p))->toBe(['on_hand' => 95, 'reserved' => 0])
        ->and(DB::table('stock_movements')->where('type', 'shipment')->count())->toBe(1);
});

it('either ships or cancels, never both', function () {
    $p = ($this->product)();
    $order = ($this->order)('packed', [$p->id => 5]);
    $jobs = [];
    foreach (range(1, 8) as $i) {
        $jobs[] = $i % 2 ? ($this->job)('Orders\\ShipOrder', $order, $this->picker) : ($this->job)('Orders\\CancelOrder', $order, $this->manager, 'race');
    }

    expect(($this->race)($jobs)['ok'])->toBe(1)
        ->and(($this->level)($p))->toBe($order->refresh()->status->value === 'shipped' ? ['on_hand' => 95, 'reserved' => 0] : ['on_hand' => 100, 'reserved' => 0]);
});

it('decides a pending order once: approved, rejected or cancelled', function () {
    $p = ($this->product)();
    $order = ($this->order)('pending_approval', [$p->id => 5]);
    $jobs = [];
    foreach (range(1, 4) as $i) {
        array_push($jobs, ($this->job)('Orders\\ApproveOrder', $order, $this->manager), ($this->job)('Orders\\RejectOrder', $order, $this->manager, 'race'));
    }

    expect(($this->race)($jobs))->toEqual(['ok' => 1, 'InvalidTransition' => 7]);
    $approved = $order->refresh()->status->value === 'approved';
    expect(DB::table('pick_lists')->count())->toBe($approved ? 1 : 0)->and(($this->level)($p)['reserved'])->toBe($approved ? 5 : 0);
});

it('never leaves stock reserved when a draft is submitted and cancelled at once', function () {
    $p = ($this->product)();
    foreach (range(1, 4) as $round) {
        $order = ($this->order)('draft', [$p->id => 5]);
        $outcomes = ($this->race)([
            ['submit', [$order->id, 1, $this->rep->id]], ($this->job)('Orders\\CancelOrder', $order, $this->manager, 'race'),
            ['replaceLines', [$order->id, 1, $p->id, 7, $this->rep->id]], ($this->job)('Orders\\CancelOrder', $order, $this->manager, 'race'),
        ]);

        expect(array_diff(array_keys($outcomes), ['ok', 'InvalidTransition', 'StaleDraft']))->toBe([])
            ->and(app(StockReconciler::class)->drift())->toBe([]);
    }
});

it('gives a pick list to one of 10 pickers', function () {
    $order = ($this->order)('approved', [($this->product)()->id => 5]);
    $list = PickList::query()->where('order_id', $order->id)->sole();
    $jobs = array_map(fn (): array => ($this->job)('PickLists\\ClaimPickList', $list->id, User::factory()->create(['role' => Role::Warehouse, 'warehouse_id' => $this->wh->id])), range(1, 10));

    expect(($this->race)($jobs))->toEqual(['ok' => 1, 'AlreadyClaimed' => 9]);
});

it('counts every scan when 10 units are scanned at once, and no more', function () {
    $p = ($this->product)();
    $order = ($this->order)('approved', [$p->id => 8]);
    $list = PickList::query()->where('order_id', $order->id)->sole();
    app(ClaimPickList::class)->handle($list->id, $this->picker);
    $outcomes = ($this->race)(array_fill(0, 10, ($this->job)('PickLists\\RecordPick', $list->id, $this->picker, $list->lines()->sole()->id, $p->barcode, 1)));

    expect($outcomes['ok'])->toBe(8)->and((int) DB::table('pick_list_lines')->value('qty_picked'))->toBe(8)
        ->and(DB::table('audit_logs')->where('action', 'order.picking')->count())->toBe(1);
});

it('does not pack an order while a line is being put back', function () {
    $order = ($this->order)('picking', [($this->product)()->id => 5]);
    $list = PickList::query()->where('order_id', $order->id)->sole();
    $line = $list->lines()->sole()->id;
    ($this->race)([($this->job)('Orders\\PackOrder', $order, $this->picker), ($this->job)('PickLists\\UnpickLine', $list->id, $this->picker, $line), ($this->job)('Orders\\PackOrder', $order, $this->picker)]);

    expect([$order->refresh()->status->value, (int) DB::table('pick_list_lines')->value('qty_picked')])->toBeIn([['packed', 5], ['picking', 0]]);
});

it('finishes every kind of change to different orders of the same products, side by side', function () {
    $products = array_map(fn (): Product => ($this->product)(1_000), range(1, 3));
    $ids = array_map(fn (Product $p): int => $p->id, $products);
    $jobs = [];
    foreach (range(1, 4) as $i) {
        $lines = array_fill_keys($i % 2 ? $ids : array_reverse($ids), 1);
        array_push($jobs,
            ['submit', [($this->order)('draft', $lines)->id, 1, $this->rep->id]],
            ($this->job)('Orders\\CancelOrder', ($this->order)('approved', $lines), $this->manager, 'race'),
            ($this->job)('Orders\\RejectOrder', ($this->order)('pending_approval', $lines), $this->manager, 'race'),
            ($this->job)('Orders\\ApproveOrder', ($this->order)('pending_approval', $lines), $this->manager),
            ($this->job)('Orders\\ShipOrder', ($this->order)('packed', $lines), $this->picker),
            ($this->job)('Orders\\PackOrder', ($this->order)('picking', $lines), $this->picker),
        );
    }

    expect(($this->race)($jobs))->toBe(['ok' => 24]);
    foreach ($products as $p) {
        expect(($this->level)($p))->toBe(['on_hand' => 996, 'reserved' => 12]); // 4 shipped; 4 submitted, 4 approved, 4 packed hold stock
    }
});
