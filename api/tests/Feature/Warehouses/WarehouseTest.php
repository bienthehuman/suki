<?php

declare(strict_types=1);

use App\Actions\Catalog\CreateProduct;
use App\Actions\Catalog\CreateWarehouse;
use App\Actions\Stock\PostStockMovement;
use App\Auth\Role;
use App\Domain\Money;
use App\Domain\Stock\MovementType;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    $this->admin = User::factory()->create(['role' => Role::Admin]);
    $this->manager = User::factory()->create(['role' => Role::SalesManager]);
    $this->main = app(CreateWarehouse::class)->handle(['code' => 'main', 'name' => 'Main'], $this->admin);
    $this->south = app(CreateWarehouse::class)->handle(['code' => 'south', 'name' => 'South'], $this->admin);
    $this->rep = User::factory()->create(['role' => Role::SalesRep]);
    $this->customer = Customer::factory()->create(['sales_rep_id' => $this->rep->id, 'warehouse_id' => $this->main->id, 'credit_limit' => Money::centavos(1_000_000)]);
    $this->buyer = User::factory()->create(['role' => Role::Customer, 'customer_id' => $this->customer->id]);
    $this->picker = User::factory()->create(['role' => Role::Warehouse, 'warehouse_id' => $this->south->id]);
    $this->product = function (array $stock): Product {
        $p = app(CreateProduct::class)->handle([...Product::factory()->raw(), 'base_price' => Money::centavos(1_000)], $this->admin);
        foreach ($stock as $warehouseId => $qty) {
            app(PostStockMovement::class)->handle($p->id, $warehouseId, $qty, MovementType::Receipt, $this->admin);
        }

        return $p;
    };
    $this->as = function (User $user, string $method, string $uri, array $body = []): TestResponse {
        app('auth')->forgetGuards();

        return $this->actingAs($user, 'sanctum')->json($method, "/api/v1/{$uri}", $body);
    };
    $this->draft = fn (array $lines, ?User $as = null): int => ($this->as)($as ?? $this->buyer, 'POST', 'orders', [
        'lines' => array_map(fn ($id, $qty) => ['product_id' => $id, 'qty' => $qty], array_keys($lines), $lines),
        ...($as?->role === Role::SalesRep ? ['customer_id' => $this->customer->id] : []),
    ])->assertCreated()->json('data.id');
    $this->move = fn (int $id, Warehouse|int $to, int $version = 1, ?User $as = null): TestResponse => ($this->as)($as ?? $this->rep, 'PUT', "orders/{$id}/warehouse", ['version' => $version, 'warehouse_id' => is_int($to) ? $to : $to->id]);
    $this->problem = fn (TestResponse $r, int $status, string $slug) => $r->assertStatus($status)->assertJsonPath('type', fn (string $t) => str_ends_with($t, "/problems/{$slug}"));
    $this->levels = fn (Product ...$ps): array => array_map(fn (Product $p) => DB::table('stock_levels')->where('product_id', $p->id)->orderBy('warehouse_id')->pluck('reserved', 'warehouse_id')->map(fn ($r) => (int) $r)->all(), $ps);
});

// --- acceptance test 13

it('T13: refuses an order its home warehouse cannot fill, and submits it once moved to the warehouse that can', function () {
    $short = ($this->product)([$this->main->id => 2, $this->south->id => 50]);
    $none = ($this->product)([$this->south->id => 50]);
    $plenty = ($this->product)([$this->main->id => 50, $this->south->id => 50]);
    $id = ($this->draft)([$short->id => 5, $none->id => 1, $plenty->id => 3]);

    expect(Order::query()->findOrFail($id)->warehouse_id)->toBe($this->main->id);
    $refused = ($this->as)($this->buyer, 'POST', "orders/{$id}/submit", ['version' => 1]);
    ($this->problem)($refused, 409, 'insufficient-stock');
    expect(collect($refused->json('errors.lines'))->pluck('product_id')->sort()->values()->all())->toBe([$short->id, $none->id])
        ->and(($this->levels)($short, $none, $plenty))->toBe(array_fill(0, 3, [$this->main->id => 0, $this->south->id => 0]));

    ($this->move)($id, $this->south)->assertOk()->assertJsonPath('data.warehouse_id', $this->south->id)->assertJsonPath('data.version', 2);
    ($this->as)($this->buyer, 'POST', "orders/{$id}/submit", ['version' => 2])->assertOk()->assertJsonPath('data.status', 'approved');

    expect(($this->levels)($short, $none, $plenty))->toBe([
        [$this->main->id => 0, $this->south->id => 5],
        [$this->main->id => 0, $this->south->id => 1],
        [$this->main->id => 0, $this->south->id => 3],
    ])->and((int) DB::table('pick_lists')->where('order_id', $id)->value('warehouse_id'))->toBe($this->south->id);
});

// --- where a new order goes

it("starts a new order in the customer's home warehouse", function () {
    $this->customer->forceFill(['warehouse_id' => $this->south->id])->save();

    expect(Order::query()->findOrFail(($this->draft)([($this->product)([])->id => 1]))->warehouse_id)->toBe($this->south->id);
});

it('falls back to the first active warehouse while the home is unset or inactive', function (string $case) {
    $this->customer->forceFill(['warehouse_id' => $case === 'unset' ? null : $this->main->id])->save();
    $this->main->forceFill(['is_active' => $case === 'unset'])->save();
    $expected = $case === 'unset' ? $this->main : $this->south;

    expect(Order::query()->findOrFail(($this->draft)([($this->product)([])->id => 1]))->warehouse_id)->toBe($expected->id);
})->with(['unset', 'inactive']);

// --- moving a draft

it('lets the rep, a sales manager and an admin move a draft, and audits it', function (string $who) {
    $id = ($this->draft)([($this->product)([])->id => 1]);

    ($this->move)($id, $this->south, as: $this->{$who})->assertOk()->assertJsonPath('data.warehouse_id', $this->south->id)->assertJsonPath('data.version', 2);
    $audit = DB::table('audit_logs')->where('action', 'order.warehouse_changed')->sole();
    expect(json_decode($audit->before, true))->toEqual(['warehouse_id' => $this->main->id])
        ->and(json_decode($audit->after, true))->toEqual(['warehouse_id' => $this->south->id, 'version' => 2])
        ->and((int) $audit->actor_id)->toBe($this->{$who}->id);
})->with(['rep', 'manager', 'admin']);

it('refuses the buyer with 403, and hides the order from a picker and another rep', function () {
    $id = ($this->draft)([($this->product)([])->id => 1]);

    ($this->move)($id, $this->south, as: $this->buyer)->assertForbidden();
    ($this->move)($id, $this->south, as: $this->picker)->assertNotFound();
    ($this->move)($id, $this->south, as: User::factory()->create(['role' => Role::SalesRep]))->assertNotFound();
    expect(Order::query()->findOrFail($id)->warehouse_id)->toBe($this->main->id);
});

it('moves only a draft, at the version the caller saw, to an active warehouse', function () {
    $p = ($this->product)([$this->main->id => 10]);
    $id = ($this->draft)([$p->id => 1]);
    $this->south->forceFill(['is_active' => false])->save();

    ($this->move)($id, $this->south)->assertUnprocessable()->assertJsonValidationErrors('warehouse_id');
    ($this->move)($id, 99_999_999)->assertUnprocessable()->assertJsonValidationErrors('warehouse_id');
    ($this->problem)(($this->move)($id, $this->main, version: 2), 409, 'stale-draft');
    ($this->as)($this->buyer, 'POST', "orders/{$id}/submit", ['version' => 1])->assertOk();
    $this->south->forceFill(['is_active' => true])->save();
    ($this->problem)(($this->move)($id, $this->south, version: 2), 409, 'invalid-transition');

    expect(Order::query()->findOrFail($id)->warehouse_id)->toBe($this->main->id);
});

it('changes nothing when the draft is already there', function () {
    $id = ($this->draft)([($this->product)([])->id => 1]);

    ($this->move)($id, $this->main)->assertOk()->assertJsonPath('data.version', 1);
    expect(DB::table('audit_logs')->where('action', 'order.warehouse_changed')->exists())->toBeFalse();
});

// --- what is available

it('shows each caller what can be ordered in the warehouse that applies to them', function () {
    $p = ($this->product)([$this->main->id => 10, $this->south->id => 30]);
    ($this->as)($this->buyer, 'POST', 'orders/'.($this->draft)([$p->id => 4]).'/submit', ['version' => 1])->assertOk();
    $available = fn (User $as, string $query = '') => ($this->as)($as, 'GET', "products{$query}")->assertOk()->json('data.0.available');

    expect($available($this->buyer))->toBe(6)
        ->and($available($this->picker))->toBe(30)
        ->and($available($this->rep, "?customer_id={$this->customer->id}"))->toBe(6)
        ->and($available($this->rep, "?warehouse_id={$this->south->id}"))->toBe(30)
        ->and($available($this->admin, "?warehouse_id={$this->main->id}"))->toBe(6)
        ->and(($this->as)($this->admin, 'GET', 'products')->json('data.0'))->not->toHaveKey('available')
        ->and(($this->as)($this->buyer, 'GET', "products/by-barcode/{$p->barcode}")->json('data.available'))->toBe(6)
        ->and(($this->as)($this->picker, 'GET', "products/by-barcode/{$p->barcode}")->json('data.available'))->toBe(30);
});

it('lets only staff outside a warehouse choose whose stock to see', function () {
    ($this->product)([]);

    ($this->as)($this->buyer, 'GET', "products?warehouse_id={$this->south->id}")->assertUnprocessable()->assertJsonValidationErrors('warehouse_id');
    ($this->as)($this->picker, 'GET', "products?warehouse_id={$this->main->id}")->assertUnprocessable()->assertJsonValidationErrors('warehouse_id');
    ($this->as)($this->picker, 'GET', "products?warehouse_id={$this->south->id}")->assertOk();
    ($this->as)($this->rep, 'GET', 'products?warehouse_id=99999999')->assertUnprocessable()->assertJsonValidationErrors('warehouse_id');
});

// --- warehouse endpoints

it('lists warehouses to staff only', function () {
    foreach ([$this->admin, $this->manager, $this->rep, $this->picker] as $user) {
        expect(($this->as)($user, 'GET', 'warehouses')->assertOk()->json('data.*.code'))->toBe(['MAIN', 'SOUTH']);
    }
    ($this->as)($this->buyer, 'GET', 'warehouses')->assertForbidden();
});

it('lets an admin add a warehouse, with a stock row for every product', function () {
    $p = ($this->product)([]);

    $id = ($this->as)($this->admin, 'POST', 'warehouses', ['code' => 'north', 'name' => 'North'])->assertCreated()
        ->assertJsonPath('data.code', 'NORTH')->assertJsonPath('data.is_active', true)->json('data.id');
    expect(DB::table('stock_levels')->where('warehouse_id', $id)->pluck('product_id')->map(fn ($v) => (int) $v)->all())->toBe([$p->id]);

    ($this->as)($this->admin, 'POST', 'warehouses', ['code' => 'NORTH', 'name' => 'Again'])->assertUnprocessable()->assertJsonValidationErrors('code');
    ($this->as)($this->manager, 'POST', 'warehouses', ['code' => 'west', 'name' => 'West'])->assertForbidden();
});

it('lets an admin rename and deactivate a warehouse, keeping one active', function () {
    ($this->as)($this->admin, 'PUT', "warehouses/{$this->south->id}", ['code' => 'south', 'name' => 'Southern', 'is_active' => false])->assertOk()
        ->assertJsonPath('data.name', 'Southern')->assertJsonPath('data.is_active', false);
    ($this->as)($this->admin, 'PUT', "warehouses/{$this->main->id}", ['code' => 'main', 'name' => 'Main', 'is_active' => false])
        ->assertUnprocessable()->assertJsonValidationErrors('is_active');
    ($this->as)($this->admin, 'PUT', "warehouses/{$this->south->id}", ['code' => 'main', 'name' => 'Southern', 'is_active' => true])
        ->assertUnprocessable()->assertJsonValidationErrors('code');
    ($this->as)($this->manager, 'PUT', "warehouses/{$this->south->id}", ['code' => 'south', 'name' => 'x', 'is_active' => true])->assertForbidden();

    expect(Warehouse::query()->where('is_active', true)->pluck('code')->all())->toBe(['MAIN'])
        ->and(DB::table('audit_logs')->where('action', 'warehouse.updated')->count())->toBe(1);
});
