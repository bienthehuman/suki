<?php

declare(strict_types=1);

use App\Actions\Catalog\CreateProduct;
use App\Actions\Catalog\CreateWarehouse;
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
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    $this->admin = User::factory()->create(['role' => Role::Admin]);
    $this->main = app(CreateWarehouse::class)->handle(['code' => 'main', 'name' => 'Main'], $this->admin);
    $this->south = app(CreateWarehouse::class)->handle(['code' => 'south', 'name' => 'South'], $this->admin);
    $this->picker = User::factory()->create(['role' => Role::Warehouse, 'warehouse_id' => $this->main->id]);
    $this->southPicker = User::factory()->create(['role' => Role::Warehouse, 'warehouse_id' => $this->south->id]);
    $this->manager = User::factory()->create(['role' => Role::SalesManager]);
    $this->customer = Customer::factory()->create(['name' => 'Kanto Central']);
    // Made like real products, so every warehouse has a stock level for them.
    $make = fn (array $attrs): Product => app(CreateProduct::class)->handle([...Product::factory()->raw(), 'base_price' => Money::centavos(1_000), ...$attrs], $this->admin);
    $this->rice = $make(['sku' => 'RICE-9', 'name' => 'Jasmine rice, 25 kg', 'unit' => 'sack']);
    $this->oil = $make(['sku' => 'OIL-9', 'name' => 'Cooking oil, 1 L', 'unit' => 'bottle']);
    $this->order = function (OrderStatus $status = OrderStatus::Shipped, ?int $warehouseId = null): Order {
        $order = Order::factory()->create(['customer_id' => $this->customer->id, 'warehouse_id' => $warehouseId ?? $this->main->id]);
        foreach ([[$this->rice, 10], [$this->oil, 4]] as [$product, $qty]) {
            OrderLine::factory()->create(['order_id' => $order->id, 'product_id' => $product->id, 'qty' => $qty, 'unit_price' => Money::centavos(1_000), 'line_total' => Money::centavos(1_000 * $qty)]);
        }
        $order->forceFill(['status' => $status, 'shipped_at' => now()])->save();

        return $order;
    };
    $this->as = function (User $user, string $method, string $uri, array $body = []): TestResponse {
        app('auth')->forgetGuards();

        return $this->actingAs($user, 'sanctum')->json($method, "/api/v1/{$uri}", $body);
    };
    $this->record = fn (Order $order, array $lines, ?User $as = null, string $reason = 'Wet sacks'): TestResponse => ($this->as)($as ?? $this->picker, 'POST', "orders/{$order->id}/returns", [
        'reason' => $reason,
        'lines' => array_map(fn ($id, $qty) => ['product_id' => $id, 'qty' => $qty], array_keys($lines), $lines),
    ]);
    $this->onHand = fn (Product $p): int => (int) DB::table('stock_levels')->where('product_id', $p->id)->where('warehouse_id', $this->main->id)->value('on_hand');
    $this->problem = fn (TestResponse $r, int $status, string $slug) => $r->assertStatus($status)->assertJsonPath('type', fn (string $t) => str_ends_with($t, "/problems/{$slug}"));
});

it('records a return that moves nothing, and approving it puts the goods back on the shelf', function () {
    $order = ($this->order)();

    $id = ($this->record)($order, [$this->rice->id => 3])->assertCreated()
        ->assertJsonPath('data.status', 'pending')
        ->assertJsonPath('data.number', fn (string $n) => (bool) preg_match('/^RET-\d{4}-000001$/', $n))
        ->assertJsonPath('data.order_number', $order->number)
        ->assertJsonPath('data.customer_name', 'Kanto Central')
        ->assertJsonPath('data.reason', 'Wet sacks')
        ->assertJsonPath('data.recorded_by_name', $this->picker->name)
        ->assertJsonPath('data.lines', [['product_id' => $this->rice->id, 'sku' => 'RICE-9', 'name' => 'Jasmine rice, 25 kg', 'unit' => 'sack', 'qty' => 3]])
        ->assertJsonMissingPath('data.lines.0.unit_price')
        ->json('data.id');
    expect(($this->onHand)($this->rice))->toBe(0); // waits aside until approved

    ($this->as)($this->manager, 'POST', "returns/{$id}/approve")->assertOk()
        ->assertJsonPath('data.status', 'approved')
        ->assertJsonPath('data.decided_at', fn (?string $at) => $at !== null);
    expect(($this->onHand)($this->rice))->toBe(3)
        ->and(app(StockReconciler::class)->drift())->toBe([]);
    $movement = DB::table('stock_movements')->where('reference_type', 'order_return')->where('reference_id', $id)->sole();
    expect([$movement->type, (int) $movement->qty, (int) $movement->warehouse_id])->toBe(['return', 3, $this->main->id])
        ->and(DB::table('audit_logs')->whereIn('action', ['return.recorded', 'return.approved'])->count())->toBe(2);
    // Money isn't touched (D14).
    expect($order->refresh()->status)->toBe(OrderStatus::Shipped);

    // Decided once.
    ($this->problem)(($this->as)($this->manager, 'POST', "returns/{$id}/approve"), 409, 'invalid-transition');
    ($this->problem)(($this->as)($this->manager, 'POST', "returns/{$id}/reject", ['reason' => 'Too late']), 409, 'invalid-transition');
    expect(($this->onHand)($this->rice))->toBe(3);
});

it('rejects a return with a reason, moving nothing and freeing the units to be recorded again', function () {
    $order = ($this->order)(OrderStatus::Invoiced);
    $id = ($this->record)($order, [$this->rice->id => 10, $this->oil->id => 4])->assertCreated()->json('data.id');
    ($this->record)($order, [$this->rice->id => 1])->assertUnprocessable()
        ->assertJsonPath('errors.lines.0', "Product {$this->rice->id}: 0 of the 10 shipped can still come back.");

    ($this->as)($this->manager, 'POST', "returns/{$id}/reject", ['reason' => ''])->assertUnprocessable();
    ($this->as)($this->manager, 'POST', "returns/{$id}/reject", ['reason' => 'Not ours: wrong brand'])->assertOk()
        ->assertJsonPath('data.status', 'rejected')
        ->assertJsonPath('data.rejection_reason', 'Not ours: wrong brand');
    expect(($this->onHand)($this->rice))->toBe(0)
        ->and(DB::table('stock_movements')->where('reference_type', 'order_return')->count())->toBe(0);

    ($this->record)($order, [$this->rice->id => 10])->assertCreated();
});

it('caps each line at what was shipped, less what is pending or approved', function () {
    $order = ($this->order)();
    $first = ($this->record)($order, [$this->rice->id => 4])->assertCreated()->json('data.id');
    ($this->as)($this->manager, 'POST', "returns/{$first}/approve")->assertOk();
    ($this->record)($order, [$this->rice->id => 3])->assertCreated();

    ($this->record)($order, [$this->rice->id => 4, $this->oil->id => 5])->assertUnprocessable()
        ->assertJsonPath('errors.lines', [
            "Product {$this->rice->id}: 3 of the 10 shipped can still come back.",
            "Product {$this->oil->id}: 4 of the 4 shipped can still come back.",
        ]);
    ($this->as)($this->picker, 'GET', 'returns/returnable?order_number='.strtolower($order->number))->assertOk()
        ->assertJsonPath('data.order_id', $order->id)
        ->assertJsonPath('data.lines.0', ['product_id' => $this->rice->id, 'sku' => 'RICE-9', 'name' => 'Jasmine rice, 25 kg', 'unit' => 'sack', 'shipped' => 10, 'returned' => 4, 'pending' => 3, 'returnable' => 3])
        ->assertJsonPath('data.lines.1.returnable', 4);
});

it('refuses lines that were not on the order, bad quantities and a missing reason', function () {
    $order = ($this->order)();
    $other = Product::factory()->create();

    ($this->record)($order, [$other->id => 1])->assertUnprocessable()->assertJsonPath('errors.lines.0', "Product {$other->id} wasn't on {$order->number}.");
    ($this->record)($order, [$this->rice->id => 0])->assertUnprocessable()->assertJsonValidationErrors('lines.0.qty');
    ($this->record)($order, [$this->rice->id => 1], reason: '  ')->assertUnprocessable()->assertJsonValidationErrors('reason');
    expect(DB::table('order_returns')->count())->toBe(0);
});

it("only takes back goods that shipped from the recorder's own warehouse", function () {
    $packed = ($this->order)(OrderStatus::Packed);
    $south = ($this->order)(OrderStatus::Shipped, $this->south->id);

    ($this->record)($packed, [$this->rice->id => 1])->assertNotFound();
    ($this->record)($south, [$this->rice->id => 1])->assertNotFound();
    ($this->as)($this->picker, 'GET', "returns/returnable?order_number={$south->number}")->assertNotFound();
    ($this->as)($this->picker, 'GET', "returns/returnable?order_number={$packed->number}")->assertNotFound();
    ($this->record)($south, [$this->rice->id => 1], $this->southPicker)->assertCreated();
});

it('lets warehouse staff record and sales managers decide, and no one else', function () {
    $order = ($this->order)();
    $id = ($this->record)($order, [$this->rice->id => 1])->assertCreated()->json('data.id');

    $rep = User::factory()->create(['role' => Role::SalesRep]);
    $this->customer->forceFill(['sales_rep_id' => $rep->id])->save();
    // Each of them can see the order, so the refusal is about the permission.
    foreach ([$this->manager, $this->admin, $rep] as $user) {
        ($this->record)($order, [$this->rice->id => 1], $user)->assertForbidden();
    }
    ($this->as)($this->picker, 'POST', "returns/{$id}/approve")->assertForbidden();
    ($this->as)($this->picker, 'POST', "returns/{$id}/reject", ['reason' => 'x'])->assertForbidden();
    ($this->as)($this->admin, 'GET', 'returns')->assertForbidden();
    ($this->as)($this->admin, 'GET', "returns/{$id}")->assertNotFound();
});

it('lists returns newest first by status: managers see all, warehouse staff their own', function () {
    $mine = ($this->record)(($this->order)(), [$this->rice->id => 1])->assertCreated()->json('data.id');
    $theirs = ($this->record)(($this->order)(OrderStatus::Shipped, $this->south->id), [$this->oil->id => 2], $this->southPicker)->assertCreated()->json('data.id');
    ($this->as)($this->manager, 'POST', "returns/{$theirs}/approve")->assertOk();

    expect(($this->as)($this->manager, 'GET', 'returns')->assertOk()->json('data.*.id'))->toBe([$theirs, $mine])
        ->and(($this->as)($this->manager, 'GET', 'returns?status=pending')->json('data.*.id'))->toBe([$mine])
        ->and(($this->as)($this->picker, 'GET', 'returns')->json('data.*.id'))->toBe([$mine])
        ->and(($this->as)($this->manager, 'GET', 'returns')->json('data.0'))->not->toHaveKey('lines');
    ($this->as)($this->picker, 'GET', "returns/{$theirs}")->assertNotFound();
    ($this->as)($this->southPicker, 'GET', "returns/{$theirs}")->assertOk()->assertJsonPath('data.lines.0.qty', 2);
});
