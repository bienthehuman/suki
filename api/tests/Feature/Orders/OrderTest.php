<?php

declare(strict_types=1);

use App\Actions\Catalog\CreateProduct;
use App\Actions\Catalog\CreateWarehouse;
use App\Actions\Orders\CreateDraftOrder;
use App\Actions\Orders\SubmitOrder;
use App\Actions\Stock\PostStockMovement;
use App\Auth\Role;
use App\Domain\Money;
use App\Domain\Orders\InvalidTransition;
use App\Domain\Orders\OrderStatus;
use App\Domain\Orders\StaleDraft;
use App\Domain\Stock\MovementType;
use App\Models\Customer;
use App\Models\Order;
use App\Models\PriceList;
use App\Models\PriceListItem;
use App\Models\Product;
use App\Models\User;
use App\Support\Stock\StockReconciler;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->admin = User::factory()->create(['role' => Role::Admin]);
    $this->wh = app(CreateWarehouse::class)->handle(['code' => 'w1', 'name' => 'One'], $this->admin);
    $this->rep = User::factory()->create(['role' => Role::SalesRep]);
    $this->customer = Customer::factory()->create(['sales_rep_id' => $this->rep->id, 'credit_limit' => Money::centavos(100_000)]);
    $this->buyer = User::factory()->create(['role' => Role::Customer, 'customer_id' => $this->customer->id]);
    $this->product = function (int $stock = 100, int $price = 1_000): Product {
        $p = app(CreateProduct::class)->handle([...Product::factory()->raw(), 'base_price' => Money::centavos($price)], $this->admin);
        if ($stock > 0) {
            app(PostStockMovement::class)->handle($p->id, $this->wh->id, $stock, MovementType::Receipt, $this->admin);
        }

        return $p;
    };
    $this->as = function (User $user, string $method, string $uri, array $body = []): TestResponse {
        app('auth')->forgetGuards();

        return $this->actingAs($user, 'sanctum')->json($method, "/api/v1/{$uri}", $body);
    };
    $this->lines = fn (array $lines): array => array_map(fn ($id, $qty) => ['product_id' => $id, 'qty' => $qty], array_keys($lines), $lines);
    $this->create = fn (array $lines, ?User $as = null, array $more = []): TestResponse => ($this->as)($as ?? $this->buyer, 'POST', 'orders', [...$more, 'lines' => ($this->lines)($lines)]);
    $this->draft = fn (array $lines): int => ($this->create)($lines)->assertCreated()->json('data.id');
    $this->submit = fn (int $id, ?User $as = null, int $version = 1): TestResponse => ($this->as)($as ?? $this->buyer, 'POST', "orders/{$id}/submit", ['version' => $version]);
    $this->replace = fn (int $id, array $lines, int $version = 1, ?User $as = null): TestResponse => ($this->as)($as ?? $this->buyer, 'PUT', "orders/{$id}/lines", ['version' => $version, 'lines' => ($this->lines)($lines)]);
    $this->problem = fn (TestResponse $r, int $status, string $slug) => $r->assertStatus($status)->assertJsonPath('type', fn (string $t) => str_ends_with($t, "/problems/{$slug}"));
    $this->reserved = fn (Product $p): int => (int) DB::table('stock_levels')->where('product_id', $p->id)->value('reserved');
    $this->audits = fn (string $action) => DB::table('audit_logs')->where('action', $action);
});

// --- drafts

it('creates a draft with a number, lines and no prices yet', function () {
    $p = ($this->product)();
    ($this->create)([$p->id => 3])->assertCreated()
        ->assertJsonPath('data.number', 'SO-'.now('Asia/Manila')->format('Y').'-000001')
        ->assertJsonPath('data.status', 'draft')->assertJsonPath('data.version', 1)
        ->assertJsonPath('data.customer_id', $this->customer->id)->assertJsonPath('data.placed_by', $this->buyer->id)
        ->assertJsonPath('data.total', null)->assertJsonPath('data.subtotal', null)
        ->assertJsonPath('data.lines', [['product_id' => $p->id, 'sku' => $p->sku, 'name' => $p->name, 'unit' => $p->unit, 'qty' => 3, 'unit_price' => null, 'line_total' => null]]);

    expect(($this->reserved)($p))->toBe(0)->and(($this->audits)('order.created')->count())->toBe(1);
});

it("numbers by Manila's year", function (string $utc, string $number) {
    $this->travelTo($utc);
    expect(($this->create)([($this->product)()->id => 1])->json('data.number'))->toBe($number);
})->with([['2026-12-31 15:59:59', 'SO-2026-000001'], ['2026-12-31 16:00:00', 'SO-2027-000001']]);

it('lets a rep order for their own customers only', function () {
    $p = ($this->product)();
    $other = Customer::factory()->create(['sales_rep_id' => User::factory()->create(['role' => Role::SalesRep])->id]);

    ($this->create)([$p->id => 1], $this->rep, ['customer_id' => $this->customer->id])->assertCreated();
    $taken = ($this->create)([$p->id => 1], $this->rep, ['customer_id' => $other->id]);
    $unknown = ($this->create)([$p->id => 1], $this->rep, ['customer_id' => 999_999]);
    ($this->problem)($taken, 422, 'validation');
    expect($taken->json())->toBe($unknown->json());
    ($this->problem)(($this->create)([$p->id => 1], $this->rep), 422, 'validation');
});

it('keeps a buyer to their own company', function () {
    $p = ($this->product)();
    $other = Customer::factory()->create();

    ($this->create)([$p->id => 1], null, ['customer_id' => $this->customer->id])->assertCreated();
    ($this->problem)(($this->create)([$p->id => 1], null, ['customer_id' => $other->id]), 422, 'validation');
    expect(DB::table('orders')->where('customer_id', $other->id)->count())->toBe(0);
});

it('lets nobody else create an order', function (Role $role) {
    $user = User::factory()->create(['role' => $role, 'warehouse_id' => $role === Role::Warehouse ? $this->wh->id : null]);
    ($this->problem)(($this->create)([($this->product)()->id => 1], $user, ['customer_id' => $this->customer->id]), 403, 'forbidden');
})->with([Role::Admin, Role::SalesManager, Role::Warehouse]);

it('needs a login', function () {
    foreach ([['POST', 'orders'], ['GET', 'orders/1'], ['PUT', 'orders/1/lines'], ['POST', 'orders/1/submit']] as [$method, $uri]) {
        ($this->problem)($this->json($method, "/api/v1/{$uri}"), 401, 'unauthenticated');
    }
});

it('refuses lines that make no sense', function (Closure $lines) {
    $p = ($this->product)();
    ($this->problem)(($this->as)($this->buyer, 'POST', 'orders', ['lines' => $lines($p->id)]), 422, 'validation');
    expect(DB::table('orders')->count())->toBe(0)->and(DB::table('number_sequences')->where('name', 'order')->where('period', '<>', 'lock')->count())->toBe(0);
})->with([
    'none' => [fn () => []],
    'not a list' => [fn ($id) => ['a' => ['product_id' => $id, 'qty' => 1]]],
    'zero' => [fn ($id) => [['product_id' => $id, 'qty' => 0]]],
    'negative' => [fn ($id) => [['product_id' => $id, 'qty' => -1]]],
    'too many' => [fn ($id) => [['product_id' => $id, 'qty' => 1_000_001]]],
    'a fraction' => [fn ($id) => [['product_id' => $id, 'qty' => 1.5]]],
    'the same product twice' => [fn ($id) => [['product_id' => $id, 'qty' => 1], ['product_id' => $id, 'qty' => 2]]],
    'an unknown product' => [fn ($id) => [['product_id' => $id + 999, 'qty' => 1]]],
    '201 lines' => [fn ($id) => array_map(fn ($i) => ['product_id' => $id + $i, 'qty' => 1], range(1, 201))],
]);

it('refuses an inactive product, customer or warehouse', function () {
    $p = ($this->product)();
    $p->forceFill(['is_active' => false])->save();
    ($this->problem)(($this->create)([$p->id => 1]), 422, 'validation');

    $p->forceFill(['is_active' => true])->save();
    $this->customer->forceFill(['is_active' => false])->save();
    ($this->problem)(($this->create)([$p->id => 1], $this->rep, ['customer_id' => $this->customer->id]), 422, 'validation');
    expect(DB::table('orders')->count())->toBe(0);
});

it('replaces the lines of a draft and bumps its version', function () {
    [$a, $b] = [($this->product)(), ($this->product)()];
    $id = ($this->draft)([$a->id => 1]);

    ($this->replace)($id, [$b->id => 2, $a->id => 5])->assertOk()->assertJsonPath('data.version', 2)
        ->assertJsonPath('data.lines.0.product_id', $b->id)->assertJsonPath('data.lines.1.qty', 5);
    ($this->problem)(($this->replace)($id, [$a->id => 9]), 409, 'stale-draft');
    ($this->replace)($id, [$a->id => 9], 2)->assertOk()->assertJsonPath('data.version', 3);
    ($this->replace)($id, [$b->id => 1], 3, $this->rep)->assertOk();

    expect(($this->audits)('order.lines_replaced')->count())->toBe(3);
    ($this->problem)(($this->replace)($id, []), 422, 'validation');
});

it('keeps the old lines when the new ones are refused', function () {
    $p = ($this->product)();
    $id = ($this->draft)([$p->id => 1]);

    ($this->problem)(($this->replace)($id, [$p->id => 2, 999_999 => 1]), 422, 'validation');
    ($this->as)($this->buyer, 'GET', "orders/{$id}")->assertJsonPath('data.lines.0.qty', 1)->assertJsonPath('data.version', 1);
});

// --- scope

it('hides an order outside the scope of a user, on every endpoint', function (string $who) {
    $id = ($this->draft)([($this->product)()->id => 1]);
    $user = match ($who) {
        'another buyer' => User::factory()->create(['role' => Role::Customer, 'customer_id' => Customer::factory()]),
        'another rep' => User::factory()->create(['role' => Role::SalesRep]),
        'warehouse' => User::factory()->create(['role' => Role::Warehouse, 'warehouse_id' => $this->wh->id]),
    };
    $missing = ($this->as)($user, 'GET', 'orders/999999')->json();

    foreach ([($this->as)($user, 'GET', "orders/{$id}"), ($this->replace)($id, [1 => 1], 1, $user), ($this->submit)($id, $user)] as $response) {
        ($this->problem)($response, 404, 'not-found');
        expect($response->json())->toBe($missing);
    }
})->with(['another buyer', 'another rep', 'warehouse']);

it('lets staff see an order but not edit or submit it', function (Role $role) {
    $id = ($this->draft)([($this->product)()->id => 1]);
    $user = User::factory()->create(['role' => $role]);

    ($this->as)($user, 'GET', "orders/{$id}")->assertOk()->assertJsonPath('data.id', $id);
    ($this->problem)(($this->replace)($id, [1 => 1], 1, $user), 403, 'forbidden');
    ($this->problem)(($this->submit)($id, $user), 403, 'forbidden');
})->with([Role::Admin, Role::SalesManager]);

it('answers 404 to an id that cannot exist', function (string $id) {
    ($this->problem)(($this->as)($this->buyer, 'GET', "orders/{$id}"), 404, 'not-found');
})->with(['0', 'abc', '99999999999999999999999', '-1']);

// --- submit

it('reserves, prices, approves and creates the pick list in one go', function () {
    $list = PriceList::factory()->create();
    $this->customer->update(['price_list_id' => $list->id]);
    [$a, $b] = [($this->product)(10, 1_000), ($this->product)(10, 500)];
    PriceListItem::factory()->create(['price_list_id' => $list->id, 'product_id' => $a->id, 'min_qty' => 5, 'unit_price' => Money::centavos(800)]);
    $id = ($this->draft)([$a->id => 5, $b->id => 2]);

    ($this->submit)($id)->assertOk()->assertJsonPath('data.status', 'approved')
        ->assertJsonPath('data.total', ['amount' => 5_000, 'formatted' => '₱50.00'])->assertJsonPath('data.subtotal.amount', 5_000)
        ->assertJsonPath('data.lines.0.unit_price.amount', 800)->assertJsonPath('data.lines.0.line_total.amount', 4_000)
        ->assertJsonPath('data.lines.1.line_total.formatted', '₱10.00');

    $order = Order::query()->findOrFail($id);
    expect([($this->reserved)($a), ($this->reserved)($b)])->toBe([5, 2])
        ->and($order->submitted_at)->not->toBeNull()->and($order->getAttribute('approved_at'))->not->toBeNull()->and($order->getAttribute('approved_by'))->toBeNull()
        ->and(DB::table('pick_lists')->where('order_id', $id)->where('status', 'open')->where('warehouse_id', $this->wh->id)->count())->toBe(1)
        ->and(array_map(intval(...), DB::table('pick_list_lines')->orderBy('order_line_id')->pluck('qty_to_pick')->all()))->toBe([5, 2])
        ->and(app(StockReconciler::class)->drift())->toBe([]);

    $audit = json_decode(($this->audits)('order.submitted')->sole()->after, true);
    expect($audit)->toEqual(['status' => 'approved', 'total' => 5_000, 'exposure' => 0, 'credit_limit' => 100_000, 'on_hold' => false]);
});

it('sends an order over the limit to a manager, with its stock reserved and no pick list', function () {
    $p = ($this->product)(10, 60_000);
    ($this->submit)(($this->draft)([$p->id => 1]))->assertJsonPath('data.status', 'approved');
    $second = ($this->draft)([$p->id => 1]);
    ($this->submit)($second)->assertOk()->assertJsonPath('data.status', 'pending_approval')->assertJsonPath('data.total.amount', 60_000);

    expect(($this->reserved)($p))->toBe(2)->and(DB::table('pick_lists')->count())->toBe(1)
        ->and(Order::query()->findOrFail($second)->getAttribute('approved_at'))->toBeNull()
        ->and(app(StockReconciler::class)->drift())->toBe([]);
});

it('sends every order of a customer on hold to a manager', function () {
    $this->customer->forceFill(['is_on_hold' => true, 'hold_reason' => 'late'])->save();
    ($this->submit)(($this->draft)([($this->product)()->id => 1]))->assertOk()->assertJsonPath('data.status', 'pending_approval');
});

it('answers 409 listing every short line, and leaves the draft as it was', function () {
    [$a, $b, $c] = [($this->product)(4), ($this->product)(10), ($this->product)(0)];
    $id = ($this->draft)([$c->id => 3, $b->id => 10, $a->id => 10]);
    $response = ($this->submit)($id);

    ($this->problem)($response, 409, 'insufficient-stock');
    expect($response->json('detail'))->toBe("2 lines can't be reserved.")->and($response->json('errors.lines'))->toEqual([
        ['product_id' => $a->id, 'sku' => $a->sku, 'requested' => 10, 'available' => 4],
        ['product_id' => $c->id, 'sku' => $c->sku, 'requested' => 3, 'available' => 0],
    ]);
    expect(($this->reserved)($b))->toBe(0)->and(Order::query()->findOrFail($id)->status)->toBe(OrderStatus::Draft)
        ->and(($this->audits)('order.submitted')->count())->toBe(0)->and(DB::table('pick_lists')->count())->toBe(0);

    ($this->replace)($id, [$a->id => 4, $b->id => 10])->assertOk();
    ($this->submit)($id, null, 2)->assertOk()->assertJsonPath('data.status', 'approved');
});

it('refuses to submit or change an order twice, and says which status it is in', function () {
    $p = ($this->product)();
    $id = ($this->draft)([$p->id => 1]);
    ($this->submit)($id)->assertOk();

    foreach ([($this->submit)($id), ($this->replace)($id, [$p->id => 9])] as $response) {
        ($this->problem)($response, 409, 'invalid-transition');
        expect($response->json('errors.status'))->toBe('approved');
    }
    expect(($this->reserved)($p))->toBe(1);
});

it('refuses to submit a version the buyer has not seen', function () {
    $p = ($this->product)();
    $id = ($this->draft)([$p->id => 1]);
    ($this->replace)($id, [$p->id => 50], 1, $this->rep)->assertOk();

    $response = ($this->submit)($id);
    ($this->problem)($response, 409, 'stale-draft');
    expect($response->json('errors.version'))->toBe(2)->and(($this->reserved)($p))->toBe(0);
    ($this->problem)(($this->as)($this->buyer, 'POST', "orders/{$id}/submit"), 422, 'validation');
});

it('refuses what stopped being for sale, or a customer who stopped being active, since the draft', function () {
    $p = ($this->product)();
    $id = ($this->draft)([$p->id => 1]);

    $p->forceFill(['is_active' => false])->save();
    ($this->problem)(($this->submit)($id), 422, 'validation');
    $p->forceFill(['is_active' => true])->save();
    $this->customer->forceFill(['is_active' => false])->save();
    ($this->problem)(($this->submit)($id, $this->rep), 422, 'validation');

    expect(($this->reserved)($p))->toBe(0)->and(Order::query()->findOrFail($id)->status)->toBe(OrderStatus::Draft);
});

it('rechecks everything under the lock, not just before it', function (string $change, string $error) {
    $p = ($this->product)();
    $id = ($this->draft)([$p->id => 1]);
    $done = false;
    // Change it at the last moment: after the first checks, while the customer is being locked.
    DB::listen(function ($query) use (&$done, $change, $id, $p): void {
        if (! $done && preg_match('/customers.*(for update|updlock)/is', $query->sql)) {
            $done = true;
            match ($change) {
                'lines' => DB::table('orders')->where('id', $id)->update(['version' => 2]),
                'status' => DB::table('orders')->where('id', $id)->update(['status' => 'cancelled']),
                'product' => DB::table('products')->where('id', $p->id)->update(['is_active' => false]),
            };
        }
    });

    expect(fn () => app(SubmitOrder::class)->handle($id, 1, $this->buyer))->toThrow($error);
    expect($done)->toBeTrue()->and(($this->reserved)($p))->toBe(0);
})->with([
    ['lines', StaleDraft::class],
    ['status', InvalidTransition::class],
    ['product', ValidationException::class],
]);

it('orders from the first active warehouse', function () {
    $p = ($this->product)();
    $this->wh->forceFill(['is_active' => false])->save();
    $second = app(CreateWarehouse::class)->handle(['code' => 'w2', 'name' => 'Two'], $this->admin);
    $id = ($this->draft)([$p->id => 1]);

    expect(Order::query()->findOrFail($id)->warehouse_id)->toBe($second->id);
    ($this->problem)(($this->submit)($id), 409, 'insufficient-stock'); // the stock is in the other one
});

it('limits the lines whoever calls the action, not just over HTTP', function () {
    $ids = Product::factory()->count(201)->create()->modelKeys();

    expect(fn () => app(CreateDraftOrder::class)->handle(null, array_fill_keys($ids, 1), $this->buyer))->toThrow(ValidationException::class, 'at most 200');
});
