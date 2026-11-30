<?php

declare(strict_types=1);

use App\Actions\Catalog\CreateProduct;
use App\Actions\Catalog\CreateWarehouse;
use App\Actions\Stock\AdjustStock;
use App\Actions\Stock\PostStockMovement;
use App\Actions\Stock\ReceiveStock;
use App\Actions\Stock\RecordCount;
use App\Actions\Stock\ReverseMovement;
use App\Auth\Role;
use App\Domain\Orders\OrderStatus;
use App\Domain\Stock\AlreadyReversed;
use App\Domain\Stock\CountBelowReserved;
use App\Domain\Stock\InsufficientStock;
use App\Domain\Stock\MovementType;
use App\Models\Order;
use App\Models\OrderLine;
use App\Models\Product;
use App\Models\User;
use App\Models\Warehouse;
use App\Support\Stock\StockReconciler;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Random\Engine\Mt19937;
use Random\Randomizer;

beforeEach(function () {
    $this->admin = User::factory()->create();
    $this->wh = app(CreateWarehouse::class)->handle(['code' => 'w1', 'name' => 'One'], $this->admin);
    $this->product = fn (): Product => app(CreateProduct::class)->handle(Product::factory()->raw(), $this->admin);
    $this->p = ($this->product)();
    $this->picker = User::factory()->create(['role' => Role::Warehouse, 'warehouse_id' => $this->wh->id]);
    $this->level = fn (?Product $p = null) => array_map(intval(...), (array) DB::table('stock_levels')->where('product_id', ($p ?? $this->p)->id)->where('warehouse_id', $this->wh->id)->first(['on_hand', 'reserved']));
    $this->receive = fn (int $qty, ?Product $p = null) => app(ReceiveStock::class)->handle($this->wh->id, [($p ?? $this->p)->id => $qty], $this->picker)[0];
    // Reserving through orders arrives in 1.4; until then set up both sides of the invariant directly.
    $this->reserve = function (int $qty, ?Product $p = null): Order {
        $order = Order::factory()->create(['warehouse_id' => $this->wh->id, 'status' => OrderStatus::Approved]);
        OrderLine::factory()->create(['order_id' => $order->id, 'product_id' => ($p ?? $this->p)->id, 'qty' => $qty]);
        DB::table('stock_levels')->where('product_id', ($p ?? $this->p)->id)->where('warehouse_id', $this->wh->id)->increment('reserved', $qty);

        return $order;
    };
    $this->clean = fn () => expect(app(StockReconciler::class)->drift())->toBe([]);
});

it('receives several products, with one audit row', function () {
    $q = ($this->product)();
    app(ReceiveStock::class)->handle($this->wh->id, [$q->id => 3, $this->p->id => 5], $this->picker);

    expect(($this->level)())->toBe(['on_hand' => 5, 'reserved' => 0])->and(($this->level)($q)['on_hand'])->toBe(3)
        ->and(DB::table('audit_logs')->where('action', 'stock.received')->count())->toBe(1);
    ($this->clean)();
});

it('saves nothing when one line of a receipt fails', function () {
    expect(fn () => app(ReceiveStock::class)->handle($this->wh->id, [$this->p->id => 5, 999_999 => 1], $this->picker))->toThrow(ValidationException::class);
    expect(($this->level)()['on_hand'])->toBe(0)->and(DB::table('stock_movements')->count())->toBe(0);
});

it('refuses to adjust away stock that is missing or reserved', function () {
    ($this->receive)(5);
    ($this->reserve)(3);

    try {
        app(AdjustStock::class)->handle($this->wh->id, $this->p->id, -3, 'damaged', $this->admin);
        $this->fail('expected InsufficientStock');
    } catch (InsufficientStock $e) {
        expect($e->errors['lines'][0])->toBe(['product_id' => $this->p->id, 'requested' => 3, 'available' => 2]);
    }

    app(AdjustStock::class)->handle($this->wh->id, $this->p->id, -2, 'damaged', $this->admin);
    expect(($this->level)())->toBe(['on_hand' => 3, 'reserved' => 3]);
    ($this->clean)();
});

it('reverses a movement exactly once', function () {
    $receipt = ($this->receive)(5);
    $reversal = app(ReverseMovement::class)->handle($receipt->id, 'typo', $this->admin);

    expect($reversal->qty)->toBe(-5)->and($reversal->type)->toBe(MovementType::Adjustment)->and($reversal->reverses_movement_id)->toBe($receipt->id)
        ->and(($this->level)()['on_hand'])->toBe(0)
        ->and(fn () => app(ReverseMovement::class)->handle($receipt->id, 'again', $this->admin))->toThrow(AlreadyReversed::class)
        ->and(DB::table('stock_movements')->count())->toBe(2);

    app(ReverseMovement::class)->handle($reversal->id, 'it was right', $this->admin);
    expect(($this->level)()['on_hand'])->toBe(5);
    ($this->clean)();
});

it('refuses to reverse stock that has since been reserved', function () {
    $receipt = ($this->receive)(5);
    ($this->reserve)(1);

    expect(fn () => app(ReverseMovement::class)->handle($receipt->id, 'typo', $this->admin))->toThrow(InsufficientStock::class);
    expect(DB::table('stock_reversals')->count())->toBe(0);
});

it('consumes the reservation when shipping, and shipments cannot be reversed', function () {
    ($this->receive)(5);
    $order = ($this->reserve)(3);
    $order->update(['status' => OrderStatus::Shipped]);
    $shipment = app(PostStockMovement::class)->handle($this->p->id, $this->wh->id, -3, MovementType::Shipment, $this->picker, reference: ['order', $order->id]);

    expect(($this->level)())->toBe(['on_hand' => 2, 'reserved' => 0])
        ->and(fn () => app(ReverseMovement::class)->handle($shipment->id, 'x', $this->admin))->toThrow(ValidationException::class)
        ->and(fn () => app(PostStockMovement::class)->handle($this->p->id, $this->wh->id, -1, MovementType::Shipment, $this->picker))->toThrow(InsufficientStock::class);
    ($this->clean)();
});

it('posts only the differences of a count', function () {
    $q = ($this->product)();
    ($this->receive)(5);
    ($this->receive)(5, $q);
    $movements = app(RecordCount::class)->handle($this->wh->id, [$q->id => 5, $this->p->id => 2], $this->picker);

    expect($movements)->toHaveCount(1)->and($movements[0]->qty)->toBe(-3)->and($movements[0]->type)->toBe(MovementType::Count)
        ->and(($this->level)()['on_hand'])->toBe(2);
    ($this->clean)();
});

it('refuses a count below reserved, naming every order, and posts nothing', function () {
    $q = ($this->product)();
    ($this->receive)(5);
    ($this->receive)(5, $q);
    $a = ($this->reserve)(2);
    $b = ($this->reserve)(1);

    try {
        app(RecordCount::class)->handle($this->wh->id, [$q->id => 1, $this->p->id => 2], $this->picker);
        $this->fail('expected CountBelowReserved');
    } catch (CountBelowReserved $e) {
        expect($e->errors['lines'])->toBe([['product_id' => $this->p->id, 'counted' => 2, 'reserved' => 3, 'orders' => [$a->number, $b->number]]]);
    }

    expect(($this->level)($q)['on_hand'])->toBe(5);
    app(RecordCount::class)->handle($this->wh->id, [$this->p->id => 3], $this->picker);
    ($this->clean)();
});

it('checks permissions, and hides other warehouses', function () {
    $other = User::factory()->role(Role::Warehouse)->create();
    $lines = [$this->p->id => 1];

    expect(fn () => app(ReceiveStock::class)->handle($this->wh->id, $lines, $other))->toThrow(ModelNotFoundException::class)
        ->and(fn () => app(RecordCount::class)->handle($this->wh->id, $lines, $other))->toThrow(ModelNotFoundException::class)
        ->and(fn () => app(ReceiveStock::class)->handle($this->wh->id, $lines, $this->admin))->toThrow(AuthorizationException::class)
        ->and(fn () => app(RecordCount::class)->handle($this->wh->id, $lines, $this->admin))->toThrow(AuthorizationException::class)
        ->and(fn () => app(AdjustStock::class)->handle($this->wh->id, $this->p->id, 1, 'x', $this->picker))->toThrow(AuthorizationException::class)
        ->and(fn () => app(CreateProduct::class)->handle(Product::factory()->raw(), $this->picker))->toThrow(AuthorizationException::class)
        ->and(fn () => app(CreateWarehouse::class)->handle(['code' => 'x', 'name' => 'x'], $this->picker))->toThrow(AuthorizationException::class);

    $receipt = ($this->receive)(1);
    expect(fn () => app(ReverseMovement::class)->handle($receipt->id, 'x', $this->picker))->toThrow(AuthorizationException::class)
        ->and(fn () => app(ReverseMovement::class)->handle($receipt->id, 'x', $other))->toThrow(ModelNotFoundException::class);
});

it('rejects bad input', function (Closure $call) {
    expect(fn () => $call($this))->toThrow(ValidationException::class);
})->with([
    'no lines' => [fn ($t) => app(ReceiveStock::class)->handle($t->wh->id, [], $t->picker)],
    'zero receipt' => [fn ($t) => app(ReceiveStock::class)->handle($t->wh->id, [$t->p->id => 0], $t->picker)],
    'huge receipt' => [fn ($t) => app(ReceiveStock::class)->handle($t->wh->id, [$t->p->id => 1_000_001], $t->picker)],
    'negative count' => [fn ($t) => app(RecordCount::class)->handle($t->wh->id, [$t->p->id => -1], $t->picker)],
    'zero adjustment' => [fn ($t) => app(AdjustStock::class)->handle($t->wh->id, $t->p->id, 0, 'x', $t->admin)],
    'blank reason' => [fn ($t) => app(AdjustStock::class)->handle($t->wh->id, $t->p->id, 1, '  ', $t->admin)],
    'unknown product' => [fn ($t) => app(AdjustStock::class)->handle($t->wh->id, 999_999, 1, 'x', $t->admin)],
    'overflow' => [fn ($t) => app(PostStockMovement::class)->handle($t->p->id, $t->wh->id, PostStockMovement::MAX_ON_HAND, MovementType::Receipt, $t->picker) && app(PostStockMovement::class)->handle($t->p->id, $t->wh->id, 1, MovementType::Receipt, $t->picker)],
]);

it('gives new products and warehouses their stock rows', function () {
    $two = app(CreateWarehouse::class)->handle(['code' => 'w2', 'name' => 'Two'], $this->admin);
    $q = ($this->product)();

    expect(DB::table('stock_levels')->whereIn('product_id', [$this->p->id, $q->id])->whereIn('warehouse_id', [$this->wh->id, $two->id])->count())->toBe(4);
    ($this->clean)();
});

it('reports each kind of drift, logs it, and changes nothing', function () {
    ($this->receive)(5);
    $this->artisan('stock:reconcile')->assertSuccessful();

    $level = fn () => DB::table('stock_levels')->where('product_id', $this->p->id);
    $level()->update(['on_hand' => 7, 'reserved' => 1]);
    Warehouse::factory()->create(); // created behind the action's back: no stock rows
    $drift = app(StockReconciler::class)->drift();

    expect(array_column($drift, 'problem'))->toEqualCanonicalizing(['on_hand', 'reserved', 'missing stock level']);
    expect(collect($drift)->firstWhere('problem', 'on_hand'))->toMatchArray(['stored' => 7, 'expected' => 5]);

    Log::spy();
    $this->artisan('stock:reconcile')->assertFailed();
    Log::shouldHaveReceived('critical')->once();
    expect((int) $level()->value('on_hand'))->toBe(7);
});

it('schedules the reconcile nightly', function () {
    $this->artisan('schedule:list')->expectsOutputToContain('stock:reconcile')->assertSuccessful();
});

it('T7: keeps on_hand equal to the sum of movements through a random workload', function (int $seed) {
    $random = new Randomizer(new Mt19937($seed));
    $products = array_map(fn () => ($this->product)(), range(1, 5));
    $expected = array_fill_keys(array_column($products, 'id'), 0);
    $held = $expected;
    $movements = [];
    $refused = 0;

    for ($i = 0; $i < 200; $i++) {
        $p = $products[$random->getInt(0, 4)];
        $n = $random->getInt(1, 30);

        try {
            switch ($random->getInt(0, 5)) {
                case 0: $movements[] = ($this->receive)($n, $p);
                    $expected[$p->id] += $n;
                    break;
                case 1: $q = $random->getInt(0, 1) ? $n : -$n;
                    $movements[] = app(AdjustStock::class)->handle($this->wh->id, $p->id, $q, 'random', $this->admin);
                    $expected[$p->id] += $q;
                    break;
                case 2: app(RecordCount::class)->handle($this->wh->id, [$p->id => $n], $this->picker);
                    $expected[$p->id] = $n;
                    break;
                case 3: if ($movements) {
                    $m = $movements[$random->getInt(0, count($movements) - 1)];
                    app(ReverseMovement::class)->handle($m->id, 'random', $this->admin);
                    $expected[$m->product_id] -= $m->qty;
                } break;
                case 4: if ($n <= $expected[$p->id] - $held[$p->id]) {
                    ($this->reserve)($n, $p);
                    $held[$p->id] += $n;
                } break;
                case 5: $order = Order::query()->where('status', OrderStatus::Approved)->first();
                    if ($order) {
                        $line = $order->lines()->sole();
                        app(PostStockMovement::class)->handle($line->product_id, $this->wh->id, -$line->qty, MovementType::Shipment, $this->picker);
                        $order->update(['status' => OrderStatus::Shipped]);
                        $expected[$line->product_id] -= $line->qty;
                        $held[$line->product_id] -= $line->qty;
                    } break;
            }
        } catch (InsufficientStock|CountBelowReserved|AlreadyReversed) {
            $refused++;
        }
    }

    foreach ($products as $p) {
        $sum = (int) DB::table('stock_movements')->where('product_id', $p->id)->sum('qty');
        expect(($this->level)($p))->toBe(['on_hand' => $sum, 'reserved' => $held[$p->id]])->and($sum)->toBe($expected[$p->id]);
    }
    expect($refused)->toBeGreaterThan(10)->and(DB::table('stock_movements')->distinct()->count('type'))->toBe(4);
    ($this->clean)();
})->with([1, 2, 3]);
