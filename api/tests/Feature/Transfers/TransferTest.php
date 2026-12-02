<?php

declare(strict_types=1);

use App\Actions\Catalog\CreateProduct;
use App\Actions\Catalog\CreateWarehouse;
use App\Actions\Stock\PostStockMovement;
use App\Auth\Role;
use App\Domain\Money;
use App\Domain\Orders\OrderStatus;
use App\Domain\Stock\MovementType;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderLine;
use App\Models\Product;
use App\Models\StockTransfer;
use App\Models\User;
use App\Support\Stock\StockReconciler;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    $this->admin = User::factory()->create(['role' => Role::Admin]);
    $this->main = app(CreateWarehouse::class)->handle(['code' => 'main', 'name' => 'Main'], $this->admin);
    $this->south = app(CreateWarehouse::class)->handle(['code' => 'south', 'name' => 'South'], $this->admin);
    $this->other = app(CreateWarehouse::class)->handle(['code' => 'other', 'name' => 'Other'], $this->admin);
    $this->sender = User::factory()->create(['role' => Role::Warehouse, 'warehouse_id' => $this->main->id]);
    $this->receiver = User::factory()->create(['role' => Role::Warehouse, 'warehouse_id' => $this->south->id]);
    $this->outsider = User::factory()->create(['role' => Role::Warehouse, 'warehouse_id' => $this->other->id]);
    $this->manager = User::factory()->create(['role' => Role::SalesManager]);
    $this->product = function (int $stock): Product {
        $p = app(CreateProduct::class)->handle([...Product::factory()->raw(), 'base_price' => Money::centavos(1_000)], $this->admin);
        app(PostStockMovement::class)->handle($p->id, $this->main->id, $stock, MovementType::Receipt, $this->admin);

        return $p;
    };
    $this->as = function (User $user, string $method, string $uri, array $body = []): TestResponse {
        app('auth')->forgetGuards();

        return $this->actingAs($user, 'sanctum')->json($method, "/api/v1/{$uri}", $body);
    };
    $this->create = fn (array $lines, array $more = []): TestResponse => ($this->as)($this->admin, 'POST', 'transfers', [
        'from_warehouse_id' => $this->main->id, 'to_warehouse_id' => $this->south->id,
        'lines' => array_map(fn ($id, $qty) => ['product_id' => $id, 'qty' => $qty], array_keys($lines), $lines), ...$more,
    ]);
    $this->open = fn (array $lines): int => ($this->create)($lines)->assertCreated()->json('data.id');
    $this->ship = fn (int $id, ?User $as = null): TestResponse => ($this->as)($as ?? $this->sender, 'POST', "transfers/{$id}/ship");
    $this->receive = fn (int $id, array $lines, ?User $as = null): TestResponse => ($this->as)($as ?? $this->receiver, 'POST', "transfers/{$id}/receive", ['lines' => $lines]);
    $this->problem = fn (TestResponse $r, int $status, string $slug) => $r->assertStatus($status)->assertJsonPath('type', fn (string $t) => str_ends_with($t, "/problems/{$slug}"));
    $this->stock = fn (Product $p): array => DB::table('stock_levels')->where('product_id', $p->id)->whereIn('warehouse_id', [$this->main->id, $this->south->id])->orderBy('warehouse_id')->pluck('on_hand')->map(fn ($v) => (int) $v)->all();
    $this->clean = fn () => expect(app(StockReconciler::class)->drift())->toBe([]);
});

// --- acceptance test 14

it('T14: moves stock out at shipping and in at receiving, recording a short receipt as lost', function () {
    $rice = ($this->product)(100);
    $oil = ($this->product)(50);
    $id = ($this->open)([$rice->id => 30, $oil->id => 10]);
    ($this->clean)();
    expect(($this->stock)($rice))->toBe([100, 0]); // planning moves nothing (D22)

    ($this->ship)($id)->assertOk()->assertJsonPath('data.status', 'in_transit');
    expect(($this->stock)($rice))->toBe([70, 0])->and(($this->stock)($oil))->toBe([40, 0]);
    ($this->clean)(); // in transit: in neither warehouse, and that is consistent

    ($this->receive)($id, [['product_id' => $rice->id, 'qty' => 28, 'reason' => 'Two sacks torn in the truck'], ['product_id' => $oil->id, 'qty' => 10]])->assertOk()
        ->assertJsonPath('data.status', 'received')
        ->assertJsonPath('data.lines.0', ['product_id' => $rice->id, 'sku' => $rice->sku, 'name' => $rice->name, 'qty' => 30, 'qty_received' => 28, 'lost' => 2, 'lost_reason' => 'Two sacks torn in the truck'])
        ->assertJsonPath('data.lines.1.lost', 0)->assertJsonPath('data.lines.1.lost_reason', null);
    expect(($this->stock)($rice))->toBe([70, 28])->and(($this->stock)($oil))->toBe([40, 10]);
    ($this->clean)();

    $types = DB::table('stock_movements')->where('reference_type', 'stock_transfer')->where('reference_id', $id)->orderBy('id')->get(['type', 'qty', 'warehouse_id'])->map(fn ($m) => [$m->type, (int) $m->qty, (int) $m->warehouse_id])->all();
    expect($types)->toBe([['transfer_out', -30, $this->main->id], ['transfer_out', -10, $this->main->id], ['transfer_in', 28, $this->south->id], ['transfer_in', 10, $this->south->id]])
        ->and(DB::table('audit_logs')->whereIn('action', ['transfer.created', 'transfer.shipped', 'transfer.received'])->count())->toBe(3);
});

// --- planning

it('numbers transfers and lets only admins plan them', function () {
    $p = ($this->product)(10);

    ($this->create)([$p->id => 1])->assertCreated()->assertJsonPath('data.number', 'TR-'.now('Asia/Manila')->format('Y').'-000001')->assertJsonPath('data.status', 'open');
    foreach ([$this->manager, $this->sender] as $user) {
        ($this->as)($user, 'POST', 'transfers', ['from_warehouse_id' => $this->main->id, 'to_warehouse_id' => $this->south->id, 'lines' => [['product_id' => $p->id, 'qty' => 1]]])->assertForbidden();
    }
});

it('refuses a transfer to the same warehouse, an inactive one, or of a product that does not exist', function () {
    $p = ($this->product)(10);
    $this->other->forceFill(['is_active' => false])->save();

    ($this->create)([$p->id => 1], ['to_warehouse_id' => $this->main->id])->assertUnprocessable()->assertJsonValidationErrors('to_warehouse_id');
    ($this->create)([$p->id => 1], ['to_warehouse_id' => $this->other->id])->assertUnprocessable()->assertJsonValidationErrors('to_warehouse_id');
    ($this->create)([99_999_999 => 1])->assertUnprocessable()->assertJsonValidationErrors('lines');
    expect(StockTransfer::query()->count())->toBe(0);
});

// --- shipping

it('lets only staff of the source ship, once', function () {
    $id = ($this->open)([($this->product)(10)->id => 5]);

    ($this->ship)($id, $this->receiver)->assertForbidden();
    ($this->ship)($id, $this->admin)->assertForbidden();
    ($this->ship)($id, $this->outsider)->assertNotFound();
    ($this->ship)($id)->assertOk();
    ($this->problem)(($this->ship)($id), 409, 'invalid-transition');
});

it('loses to orders that reserved the stock first, listing every short line, and moves nothing', function () {
    [$a, $b, $c] = [($this->product)(10), ($this->product)(3), ($this->product)(50)];
    DB::table('stock_levels')->where('product_id', $a->id)->where('warehouse_id', $this->main->id)->update(['reserved' => 8]);
    $order = Order::factory()->create(['customer_id' => Customer::factory()->create()->id, 'warehouse_id' => $this->main->id, 'status' => OrderStatus::Approved]);
    OrderLine::factory()->create(['order_id' => $order->id, 'product_id' => $a->id, 'qty' => 8, 'unit_price' => Money::centavos(1), 'line_total' => Money::centavos(8)]);
    $id = ($this->open)([$a->id => 5, $b->id => 4, $c->id => 1]);

    $response = ($this->ship)($id);
    ($this->problem)($response, 409, 'insufficient-stock');
    expect($response->json('errors.lines'))->toEqual([
        ['product_id' => $a->id, 'requested' => 5, 'available' => 2, 'sku' => $a->sku],
        ['product_id' => $b->id, 'requested' => 4, 'available' => 3, 'sku' => $b->sku],
    ])->and(($this->stock)($c))->toBe([50, 0])->and(StockTransfer::query()->findOrFail($id)->status->value)->toBe('open');
    ($this->clean)();
});

// --- receiving

it('lets only staff of the destination receive, after shipping, once', function () {
    $p = ($this->product)(10);
    $id = ($this->open)([$p->id => 5]);
    $all = [['product_id' => $p->id, 'qty' => 5]];

    ($this->problem)(($this->receive)($id, $all), 409, 'invalid-transition');
    ($this->ship)($id)->assertOk();
    ($this->receive)($id, $all, $this->sender)->assertForbidden();
    ($this->receive)($id, $all, $this->outsider)->assertNotFound();
    ($this->receive)($id, $all)->assertOk()->assertJsonPath('data.lines.0.qty_received', 5);
    ($this->problem)(($this->receive)($id, $all), 409, 'invalid-transition');
    expect(($this->stock)($p))->toBe([5, 5]);
});

it('refuses more than was shipped, a shortfall without a reason, and a receipt that skips a line', function () {
    [$a, $b] = [($this->product)(10), ($this->product)(10)];
    $id = ($this->open)([$a->id => 5, $b->id => 5]);
    ($this->ship)($id)->assertOk();

    ($this->receive)($id, [['product_id' => $a->id, 'qty' => 6], ['product_id' => $b->id, 'qty' => 5]])->assertUnprocessable()->assertJsonValidationErrors('lines');
    ($this->receive)($id, [['product_id' => $a->id, 'qty' => 4], ['product_id' => $b->id, 'qty' => 5]])->assertUnprocessable()->assertJsonValidationErrors('reason');
    ($this->receive)($id, [['product_id' => $a->id, 'qty' => 5]])->assertUnprocessable()->assertJsonValidationErrors('lines');
    ($this->receive)($id, [['product_id' => $a->id, 'qty' => 5], ['product_id' => $b->id, 'qty' => 5], ['product_id' => ($this->product)(1)->id, 'qty' => 1]])->assertUnprocessable()->assertJsonValidationErrors('lines');

    expect(StockTransfer::query()->findOrFail($id)->status->value)->toBe('in_transit')->and(($this->stock)($a))->toBe([5, 0]);
    ($this->receive)($id, [['product_id' => $a->id, 'qty' => 0, 'reason' => 'Never arrived'], ['product_id' => $b->id, 'qty' => 5]])->assertOk()->assertJsonPath('data.lines.0.lost', 5);
    ($this->clean)();
});

// --- cancelling

it('lets an admin cancel before shipping, with a reason, and never after', function () {
    $p = ($this->product)(10);
    $open = ($this->open)([$p->id => 5]);
    $shipped = ($this->open)([$p->id => 5]);
    ($this->ship)($shipped)->assertOk();

    ($this->as)($this->admin, 'POST', "transfers/{$open}/cancel", ['reason' => ''])->assertUnprocessable();
    ($this->as)($this->sender, 'POST', "transfers/{$open}/cancel", ['reason' => 'x'])->assertForbidden();
    ($this->as)($this->admin, 'POST', "transfers/{$open}/cancel", ['reason' => 'Not needed'])->assertOk()->assertJsonPath('data.status', 'cancelled')->assertJsonPath('data.reason', 'Not needed');
    ($this->problem)(($this->as)($this->admin, 'POST', "transfers/{$shipped}/cancel", ['reason' => 'x']), 409, 'invalid-transition'); // D23
    ($this->problem)(($this->ship)($open), 409, 'invalid-transition');
    expect(($this->stock)($p))->toBe([5, 0]);
});

// --- who sees what

it('shows admins every transfer and warehouse staff those that touch their warehouse', function () {
    $p = ($this->product)(10);
    $mine = ($this->open)([$p->id => 1]);
    $theirs = ($this->create)([$p->id => 1], ['from_warehouse_id' => $this->other->id])->json('data.id');
    $ids = fn (User $u) => ($this->as)($u, 'GET', 'transfers')->assertOk()->json('data.*.id');

    expect($ids($this->admin))->toBe([$theirs, $mine])
        ->and($ids($this->sender))->toBe([$mine])
        ->and($ids($this->receiver))->toBe([$theirs, $mine])
        ->and($ids($this->outsider))->toBe([$theirs])
        ->and(($this->as)($this->admin, 'GET', 'transfers')->json('data.0'))->not->toHaveKey('lines');
    ($this->as)($this->sender, 'GET', "transfers/{$mine}")->assertOk()->assertJsonCount(1, 'data.lines');
    ($this->as)($this->sender, 'GET', "transfers/{$theirs}")->assertNotFound();
    ($this->as)($this->manager, 'GET', 'transfers')->assertForbidden();
    ($this->as)($this->manager, 'GET', "transfers/{$mine}")->assertNotFound();
    expect(($this->as)($this->admin, 'GET', 'transfers?status=open')->json('data'))->toHaveCount(2)
        ->and(($this->as)($this->admin, 'GET', 'transfers?status=received')->json('data'))->toHaveCount(0);
});

// --- reconcile

it('reports a transfer whose movements disagree with its status', function () {
    $p = ($this->product)(10);
    $id = ($this->open)([$p->id => 4]);
    DB::table('stock_transfers')->where('id', $id)->update(['status' => 'in_transit', 'shipped_at' => now(), 'shipped_by' => $this->sender->id]);

    expect(app(StockReconciler::class)->drift())->toBe([['product_id' => $p->id, 'warehouse_id' => $this->main->id, 'problem' => 'transfer_out of transfer '.StockTransfer::query()->findOrFail($id)->number, 'stored' => 0, 'expected' => 4]]);
});
