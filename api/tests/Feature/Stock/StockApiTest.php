<?php

declare(strict_types=1);

use App\Actions\Catalog\CreateProduct;
use App\Actions\Catalog\CreateWarehouse;
use App\Actions\Stock\StockAccess;
use App\Auth\Role;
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
    $this->manager = User::factory()->create(['role' => Role::SalesManager]);
    $this->rep = User::factory()->create(['role' => Role::SalesRep]);
    $this->buyer = User::factory()->create(['role' => Role::Customer, 'customer_id' => Customer::factory()]);
    [$this->wh, $this->wh2] = array_map(fn (string $c) => app(CreateWarehouse::class)->handle(['code' => $c, 'name' => $c], $this->admin), ['w1', 'w2']);
    [$this->picker, $this->picker2] = array_map(fn ($wh) => User::factory()->create(['role' => Role::Warehouse, 'warehouse_id' => $wh->id]), [$this->wh, $this->wh2]);
    [$this->a, $this->b] = array_map(fn (string $n) => app(CreateProduct::class)->handle([...Product::factory()->raw(), 'name' => $n, 'reorder_point' => 10], $this->admin), ['Apple', 'Banana']);
    $this->as = function (User $user, string $method, string $uri, array $body = []): TestResponse {
        app('auth')->forgetGuards();

        return $this->actingAs($user, 'sanctum')->json($method, "/api/v1/{$uri}", $body);
    };
    $this->lines = fn (array $l): array => ['lines' => array_map(fn ($id, $q) => ['product_id' => $id, 'qty' => $q], array_keys($l), $l)];
    $this->receive = fn (array $l, ?User $as = null): TestResponse => ($this->as)($as ?? $this->picker, 'POST', 'stock-receipts', ($this->lines)($l));
    $this->count = fn (array $l, ?User $as = null): TestResponse => ($this->as)($as ?? $this->picker, 'POST', 'stock-counts', ($this->lines)($l));
    $this->adjust = fn (int $qty, ?User $as = null, array $more = []): TestResponse => ($this->as)($as ?? $this->admin, 'POST', 'stock-adjustments', [...['warehouse_id' => $this->wh->id, 'product_id' => $this->a->id, 'qty' => $qty, 'reason' => 'damaged'], ...$more]);
    $this->onHand = fn (Product $p, $wh = null): int => (int) DB::table('stock_levels')->where('product_id', $p->id)->where('warehouse_id', ($wh ?? $this->wh)->id)->value('on_hand');
});

afterEach(fn () => expect(app(StockReconciler::class)->drift())->toBe([]));

it("receives into the caller's own warehouse", function () {
    ($this->receive)([$this->b->id => 5, $this->a->id => 3])->assertCreated()->assertJsonPath('data.*.qty', [5, 3])->assertJsonPath('data.0.type', 'receipt')->assertJsonPath('data.0.warehouse_id', $this->wh->id);
    ($this->receive)([$this->a->id => 7], $this->picker2)->assertCreated();
    expect([($this->onHand)($this->a), ($this->onHand)($this->b), ($this->onHand)($this->a, $this->wh2)])->toBe([3, 5, 7]);
});

it('does not receive a product that is no longer sold, but still counts it', function () {
    ($this->receive)([$this->a->id => 3])->assertCreated();
    $this->a->forceFill(['is_active' => false])->save();
    ($this->receive)([$this->b->id => 1, $this->a->id => 1])->assertStatus(422);
    expect(($this->onHand)($this->b))->toBe(0);
    ($this->count)([$this->a->id => 2])->assertCreated()->assertJsonPath('data.0.qty', -1);
});

it('posts the difference of a count, nothing if it matches, and zero is a count', function () {
    ($this->receive)([$this->a->id => 10, $this->b->id => 4]);
    ($this->count)([$this->a->id => 8, $this->b->id => 4])->assertCreated()->assertJsonPath('data.*.qty', [-2])->assertJsonPath('data.0.type', 'count');
    ($this->count)([$this->a->id => 8])->assertCreated()->assertJsonPath('data', []);
    ($this->count)([$this->b->id => 0])->assertCreated()->assertJsonPath('data.0.qty', -4);
});

it('answers 409 to a count below what is reserved', function () {
    ($this->receive)([$this->a->id => 10]);
    $o = Order::factory()->create(['warehouse_id' => $this->wh->id, 'status' => 'approved']);
    OrderLine::factory()->create(['order_id' => $o->id, 'product_id' => $this->a->id, 'qty' => 6]);
    DB::table('stock_levels')->where('product_id', $this->a->id)->where('warehouse_id', $this->wh->id)->update(['reserved' => 6]);
    $r = ($this->count)([$this->a->id => 5])->assertStatus(409);
    expect($r->json('errors.lines.0.orders'))->toBe([$o->number])->and(($this->onHand)($this->a))->toBe(10);
    ($this->adjust)(-5)->assertStatus(409);
});

it('adjusts with a reason, and reverses once', function () {
    ($this->receive)([$this->a->id => 10]);
    $id = ($this->adjust)(-4)->assertCreated()->assertJsonPath('data.reason', 'damaged')->json('data.id');
    ($this->as)($this->admin, 'POST', "stock-movements/{$id}/reverse", ['reason' => 'found'])->assertCreated()->assertJsonPath('data.qty', 4)->assertJsonPath('data.reverses_movement_id', $id);
    ($this->as)($this->admin, 'POST', "stock-movements/{$id}/reverse", ['reason' => 'again'])->assertStatus(409);
    ($this->as)($this->admin, 'POST', 'stock-movements/999999/reverse', ['reason' => 'x'])->assertNotFound();
    expect(($this->onHand)($this->a))->toBe(10);
});

it('refuses what makes no sense', function () {
    foreach ([[], ['lines' => []], ['lines' => [['product_id' => $this->a->id, 'qty' => 0]]], ['lines' => [['product_id' => $this->a->id, 'qty' => 1.5]]], ['lines' => [['product_id' => 999_999, 'qty' => 1]]],
        ['lines' => [['product_id' => $this->a->id, 'qty' => 1], ['product_id' => $this->a->id, 'qty' => 1]]]] as $bad) {
        ($this->as)($this->picker, 'POST', 'stock-receipts', $bad)->assertStatus(422);
    }
    ($this->as)($this->picker, 'POST', 'stock-counts', ['lines' => [['product_id' => $this->a->id, 'qty' => -1]]])->assertStatus(422);
    foreach ([['qty' => 0], ['reason' => ' '], ['product_id' => 999_999]] as $bad) {
        ($this->adjust)(1, null, $bad)->assertStatus(422);
    }
    ($this->adjust)(1, null, ['warehouse_id' => 999_999])->assertNotFound();
    ($this->adjust)(-1)->assertStatus(409);
    expect(DB::table('stock_movements')->count())->toBe(0);
});

it('allows each action to exactly the roles in the matrix', function () {
    ($this->receive)([$this->a->id => 10]);
    $id = (int) DB::table('stock_movements')->value('id');
    foreach (['admin', 'manager', 'rep', 'buyer', 'picker'] as $who) {
        $u = $this->{$who};
        expect([($this->receive)([$this->a->id => 1], $u)->status(), ($this->count)([$this->b->id => 0], $u)->status()])->toBe($who === 'picker' ? [201, 201] : [403, 403], $who)
            ->and(($this->adjust)(1, $u)->status())->toBe(['admin' => 201, 'buyer' => 404][$who] ?? 403, $who)
            ->and(($this->as)($u, 'POST', "stock-movements/{$id}/reverse", ['reason' => 'x'])->status())->toBe(['admin' => 201, 'buyer' => 404][$who] ?? 403, $who)
            ->and(($this->as)($u, 'GET', 'stock-levels')->status())->toBe($who === 'buyer' ? 403 : 200)
            ->and(($this->as)($u, 'GET', 'stock-movements')->status())->toBe($who === 'buyer' ? 403 : 200);
    }
    ($this->adjust)(1, $this->picker2)->assertNotFound(); // another warehouse
    ($this->as)($this->picker2, 'POST', "stock-movements/{$id}/reverse", ['reason' => 'x'])->assertNotFound();
});

it('lists stock levels, by warehouse for pickers, searched and below the reorder point', function () {
    ($this->receive)([$this->a->id => 12, $this->b->id => 9]);
    DB::table('stock_levels')->where('product_id', $this->a->id)->where('warehouse_id', $this->wh->id)->update(['reserved' => 2]);
    $get = fn (string $q, ?User $as = null) => ($this->as)($as ?? $this->picker, 'GET', "stock-levels?{$q}")->assertOk()->json('data');
    $row = $get('')[0];
    expect([$row['product_id'], $row['name'], $row['on_hand'], $row['reserved'], $row['available'], $row['reorder_point'], $row['is_active']])->toBe([$this->a->id, 'Apple', 12, 2, 10, 10, true])
        ->and($get(''))->toHaveCount(2)->and($get('', $this->manager))->toHaveCount(4)->and($get('', $this->picker2)[0]['warehouse_id'])->toBe($this->wh2->id)
        ->and(array_column($get('search=APP'), 'name'))->toBe(['Apple'])->and(array_column($get('below_reorder=1'), 'name'))->toBe(['Banana']); // Apple has exactly 10 left
    DB::table('stock_levels')->where('product_id', $this->a->id)->update(['reserved' => 0]);
    DB::table('stock_levels')->where('product_id', $this->a->id)->where('warehouse_id', $this->wh->id)->update(['reserved' => 3]);
    expect(array_column($get('below_reorder=1'), 'name'))->toBe(['Apple', 'Banana']); // 12 on the shelf, but only 9 to sell
    DB::table('stock_levels')->where('product_id', $this->a->id)->update(['reserved' => 0]);
    $page = ($this->as)($this->manager, 'GET', 'stock-levels?limit=3');
    $next = ($this->as)($this->manager, 'GET', 'stock-levels?limit=3&cursor='.$page->json('meta.next_cursor'));
    $seen = array_map(fn ($r) => [$r['product_id'], $r['warehouse_id']], [...$page->json('data'), ...$next->json('data')]);
    expect($seen)->toBe([[$this->a->id, $this->wh->id], [$this->a->id, $this->wh2->id], [$this->b->id, $this->wh->id], [$this->b->id, $this->wh2->id]]);
});

it("lists a product's movements, and a picker's own warehouse only", function () {
    ($this->receive)([$this->a->id => 1, $this->b->id => 2]);
    ($this->receive)([$this->a->id => 3], $this->picker2);
    $qty = fn (string $q, User $as) => ($this->as)($as, 'GET', "stock-movements?{$q}")->assertOk()->json('data.*.qty');
    expect($qty("product_id={$this->a->id}", $this->manager))->toBe([1, 3])->and($qty('', $this->picker))->toBe([1, 2])->and($qty('', $this->picker2))->toBe([3]);
});

it('shows a customer user no movement, whoever asks on their behalf', function () {
    ($this->receive)([$this->a->id => 1]);
    expect(app(StockAccess::class)->visible($this->buyer)->count())->toBe(0);
});

it("lists one product's stock in each warehouse the caller may see", function () {
    $ids = fn (User $as) => array_map(fn (array $l) => [$l['product_id'], $l['warehouse_id']], ($this->as)($as, 'GET', "stock-levels?product_id={$this->b->id}")->assertOk()->json('data'));

    expect($ids($this->manager))->toBe([[$this->b->id, $this->wh->id], [$this->b->id, $this->wh2->id]])
        ->and($ids($this->picker))->toBe([[$this->b->id, $this->wh->id]]); // their own warehouse only
    ($this->as)($this->manager, 'GET', 'stock-levels?product_id=x')->assertUnprocessable();
});
