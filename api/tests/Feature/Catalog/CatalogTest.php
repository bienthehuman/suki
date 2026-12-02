<?php

declare(strict_types=1);

use App\Actions\Catalog\CreateProduct;
use App\Auth\Role;
use App\Domain\Money;
use App\Models\Customer;
use App\Models\PriceList;
use App\Models\PriceListItem;
use App\Models\Product;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    $this->wh = Warehouse::factory()->create();
    $this->admin = User::factory()->create(['role' => Role::Admin]);
    $this->manager = User::factory()->create(['role' => Role::SalesManager]);
    $this->rep = User::factory()->create(['role' => Role::SalesRep]);
    $this->picker = User::factory()->create(['role' => Role::Warehouse, 'warehouse_id' => $this->wh->id]);
    $this->list = PriceList::factory()->create();
    $this->customer = Customer::factory()->create(['sales_rep_id' => $this->rep->id, 'price_list_id' => $this->list->id]);
    $this->buyer = User::factory()->create(['role' => Role::Customer, 'customer_id' => $this->customer->id]);
    $this->p = Product::factory()->create(['sku' => 'RICE-1', 'barcode' => 'abc123', 'name' => 'Jasmine Rice 100% [5kg]', 'base_price' => Money::centavos(1_000), 'reorder_point' => 7]);
    PriceListItem::factory()->create(['price_list_id' => $this->list->id, 'product_id' => $this->p->id, 'min_qty' => 10, 'unit_price' => Money::centavos(800)]);
    PriceListItem::factory()->create(['price_list_id' => $this->list->id, 'product_id' => $this->p->id, 'min_qty' => 1, 'unit_price' => Money::centavos(900)]);
    $this->as = function (User $user, string $method, string $uri, array $body = []): TestResponse {
        app('auth')->forgetGuards();

        return $this->actingAs($user, 'sanctum')->json($method, "/api/v1/{$uri}", $body);
    };
    $this->data = fn (array $more = []): array => [...['sku' => 'new-1', 'barcode' => 'bar-1', 'name' => 'New', 'unit' => 'pc', 'base_price' => 500, 'reorder_point' => 3], ...$more];
    $this->audits = fn (string $action): int => DB::table('audit_logs')->where('action', $action)->count();
});

it('shows each role its own price', function (string $who, string $query, ?int $price, array $tiers) {
    foreach (['products?'.$query, 'products/by-barcode/abc123'] as $uri) {
        if ($query !== '' && str_contains($uri, 'by-barcode')) {
            continue;
        }
        $r = ($this->as)($this->{$who}, 'GET', str_replace('ID', (string) $this->customer->id, $uri))->assertOk();
        $data = $r->json('data.0') ?? $r->json('data');
        expect($data['price']['amount'] ?? null)->toBe($price)->and(array_map(fn ($t) => [$t['min_qty'], $t['unit_price']['amount']], $data['tiers'] ?? []))->toBe($tiers)
            ->and(array_key_exists('price', $data))->toBe($price !== null)->and(array_key_exists('tiers', $data))->toBe($price !== null)
            ->and(array_key_exists('reorder_point', $data))->toBe($who !== 'buyer');
    }
})->with([
    ['admin', '', 1_000, []], ['manager', '', 1_000, []], ['rep', '', 1_000, []], ['picker', '', null, []],
    ['buyer', '', 900, [[1, 900], [10, 800]]], ['rep', 'customer_id=ID', 900, [[1, 900], [10, 800]]],
    ['manager', 'customer_id=ID', 900, [[1, 900], [10, 800]]], ['buyer', 'customer_id=ID', 900, [[1, 900], [10, 800]]],
]);

it("never shows another customer's prices", function () {
    $other = Customer::factory()->create();
    $unknown = ($this->as)($this->rep, 'GET', 'products?customer_id=999999')->assertStatus(422)->json();
    foreach (['rep' => $this->rep, 'buyer' => $this->buyer, 'picker' => $this->picker] as $user) {
        expect(($this->as)($user, 'GET', "products?customer_id={$other->id}")->assertStatus(422)->json())->toBe($unknown);
    }
    ($this->as)($this->picker, 'GET', "products?customer_id={$this->customer->id}")->assertStatus(422);
});

it('falls back to the base price when the list is inactive', function () {
    $this->list->forceFill(['is_active' => false])->save();
    $r = ($this->as)($this->buyer, 'GET', 'products');
    expect($r->json('data.0.price.amount'))->toBe(1_000)->and($r->json('data.0.tiers'))->toBe([]);
});

it('hides what is not for sale from whoever sells or buys', function () {
    $this->p->forceFill(['is_active' => false])->save();
    foreach ([$this->buyer, $this->rep] as $user) {
        ($this->as)($user, 'GET', 'products')->assertJsonPath('data', []);
        ($this->as)($user, 'GET', 'products/by-barcode/ABC123')->assertNotFound();
    }
    foreach ([$this->admin, $this->manager, $this->picker] as $user) {
        ($this->as)($user, 'GET', 'products')->assertJsonPath('data.0.is_active', false);
        ($this->as)($user, 'GET', 'products/by-barcode/ABC123')->assertOk();
    }
});

it('searches name, SKU and barcode, in any case, taking wildcards literally', function (string $search, bool $found) {
    Product::factory()->create(['sku' => 'zz-1', 'barcode' => '999', 'name' => 'Other']);
    $ids = ($this->as)($this->admin, 'GET', 'products?search='.urlencode($search))->assertOk()->json('data.*.id');
    expect($ids)->toBe($found ? [$this->p->id] : []);
})->with([['jasmine', true], ['JASMINE RICE', true], ['rice-1', true], ['Abc1', true], ['100%', true], ['[5kg]', true], ['  jasmine ', true],
    ['1%k', false], ['r_ce', false], ['[r]ice', false], ['!', false], ["'", false], ['nothing', false]]);

it('treats an empty search as none', function () {
    ($this->as)($this->admin, 'GET', 'products?search=')->assertOk()->assertJsonCount(1, 'data');
});

it('finds a product by barcode whatever the case, and no other', function () {
    ($this->as)($this->picker, 'GET', 'products/by-barcode/aBc123')->assertOk()->assertJsonPath('data.id', $this->p->id);
    foreach (['abc', 'abc1234', '%25'] as $code) {
        ($this->as)($this->picker, 'GET', "products/by-barcode/{$code}")->assertNotFound();
    }
});

it('asks the same number of questions however many products it lists', function () {
    $count = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        ($this->as)($this->buyer, 'GET', 'products')->assertOk();

        return count(DB::getQueryLog());
    };
    $count(); // loads the buyer's company once
    $one = $count();
    Product::factory()->count(5)->create();
    expect($count())->toBe($one);
});

it('adds a product with a stock row everywhere', function () {
    $r = ($this->as)($this->admin, 'POST', 'products', ($this->data)())->assertCreated()->assertJsonPath('data.sku', 'NEW-1')->assertJsonPath('data.barcode', 'BAR-1')->assertJsonPath('data.is_active', true)->assertJsonPath('data.price.amount', 500);
    expect(DB::table('stock_levels')->where('product_id', $r->json('data.id'))->count())->toBe(1)->and(($this->audits)('product.created'))->toBe(1);
});

it('changes every field of a product, audited, and keeps the rest', function () {
    $other = Product::factory()->create();
    ($this->as)($this->admin, 'PUT', "products/{$this->p->id}", ($this->data)(['is_active' => false]))->assertOk()->assertJsonPath('data.sku', 'NEW-1')->assertJsonPath('data.is_active', false);
    $this->p->refresh();
    expect([$this->p->barcode, $this->p->name, $this->p->unit, $this->p->base_price->centavos, $this->p->reorder_point])->toBe(['BAR-1', 'New', 'pc', 500, 3]);
    $audit = DB::table('audit_logs')->where('action', 'product.updated')->sole();
    expect(json_decode($audit->before, true)['sku'])->toBe('RICE-1')->and(json_decode($audit->after, true)['sku'])->toBe('NEW-1');
    ($this->as)($this->admin, 'PUT', "products/{$this->p->id}", ($this->data)(['is_active' => true]))->assertJsonPath('data.is_active', true);
    expect($other->fresh()->sku)->toBe($other->sku);
    ($this->as)($this->admin, 'PUT', 'products/999999', ($this->data)(['is_active' => true]))->assertNotFound();
});

it('refuses a SKU or barcode that is taken, in any case', function (array $taken) {
    ($this->as)($this->admin, 'POST', 'products', ($this->data)($taken))->assertStatus(422);
    $other = Product::factory()->create();
    ($this->as)($this->admin, 'PUT', "products/{$other->id}", ($this->data)([...$taken, 'is_active' => true]))->assertStatus(422);
    expect(Product::query()->count())->toBe(2)->and($other->fresh()->sku)->toBe($other->sku);
})->with([[['sku' => 'rice-1']], [['barcode' => 'ABC123']]]);

it('refuses a product that makes no sense', function (array $bad) {
    ($this->as)($this->admin, 'POST', 'products', ($this->data)($bad))->assertStatus(422);
    ($this->as)($this->admin, 'PUT', "products/{$this->p->id}", ($this->data)(['is_active' => true, ...$bad]))->assertStatus(422);
    expect($this->p->fresh()->sku)->toBe('RICE-1');
})->with([[['sku' => '']], [['sku' => str_repeat('x', 51)]], [['barcode' => null]], [['name' => '']], [['base_price' => -1]], [['base_price' => 1.5]], [['base_price' => '1.50']], [['reorder_point' => -1]], [['unit' => str_repeat('x', 21)]]]);

it('will not guess whether a changed product is active', function () {
    ($this->as)($this->admin, 'PUT', "products/{$this->p->id}", ($this->data)())->assertStatus(422);
    ($this->as)($this->admin, 'PUT', "price-lists/{$this->list->id}", ['name' => 'x'])->assertStatus(422);
});

it('lets only an admin change the catalog or see price lists', function (string $who) {
    $item = PriceListItem::query()->firstOrFail();
    $l = "price-lists/{$this->list->id}";
    foreach ([['POST', 'products', ($this->data)()], ['PUT', "products/{$this->p->id}", ($this->data)(['is_active' => true])], ['GET', 'price-lists', []], ['POST', 'price-lists', ['name' => 'x']], ['PUT', $l, ['name' => 'x', 'is_active' => true]],
        ['GET', "{$l}/items", []], ['POST', "{$l}/items", ['product_id' => $this->p->id, 'min_qty' => 99, 'unit_price' => 1]], ['PUT', "{$l}/items/{$item->id}", ['unit_price' => 1]], ['DELETE', "{$l}/items/{$item->id}", []]] as [$method, $uri, $body]) {
        ($this->as)($this->{$who}, $method, $uri, $body)->assertForbidden();
    }
    expect(Product::query()->count())->toBe(1)->and(PriceListItem::query()->count())->toBe(2)->and(PriceList::query()->count())->toBe(1);
})->with(['manager', 'rep', 'buyer', 'picker']);

it('manages a price list, audited, and prices follow', function () {
    $id = ($this->as)($this->admin, 'POST', 'price-lists', ['name' => 'Promo'])->assertCreated()->assertJsonPath('data.is_active', true)->json('data.id');
    $item = ($this->as)($this->admin, 'POST', "price-lists/{$id}/items", ['product_id' => $this->p->id, 'min_qty' => 1, 'unit_price' => 700])->assertCreated()->assertJsonPath('data.unit_price.amount', 700)->json('data.id');
    ($this->as)($this->admin, 'PUT', "price-lists/{$id}/items/{$item}", ['unit_price' => 650])->assertOk()->assertJsonPath('data.unit_price.amount', 650);
    ($this->as)($this->admin, 'PUT', "price-lists/{$id}", ['name' => 'Promo 2', 'is_active' => true])->assertOk()->assertJsonPath('data.name', 'Promo 2');
    expect(($this->as)($this->admin, 'GET', 'price-lists')->json('data.*.name'))->toBe([$this->list->name, 'Promo 2'])
        ->and(($this->as)($this->admin, 'GET', "price-lists/{$id}/items")->json('data.*.id'))->toBe([$item]);

    $this->customer->update(['price_list_id' => $id]);
    expect(($this->as)($this->buyer->fresh(), 'GET', 'products')->json('data.0.price.amount'))->toBe(650);
    ($this->as)($this->admin, 'DELETE', "price-lists/{$id}/items/{$item}")->assertNoContent();
    expect(($this->as)($this->buyer->fresh(), 'GET', 'products')->json('data.0.price.amount'))->toBe(1_000);
    foreach (['price_list.created', 'price_list.item_added', 'price_list.item_updated', 'price_list.updated', 'price_list.item_removed'] as $action) {
        expect(($this->audits)($action))->toBe(1, $action);
    }
});

it('refuses a price list or item that makes no sense, or belongs to another list', function () {
    $l = "price-lists/{$this->list->id}";
    $add = fn (array $more) => ($this->as)($this->admin, 'POST', "{$l}/items", [...['product_id' => $this->p->id, 'min_qty' => 5, 'unit_price' => 1], ...$more]);
    ($this->as)($this->admin, 'POST', 'price-lists', ['name' => $this->list->name])->assertStatus(422);
    ($this->as)($this->admin, 'POST', 'price-lists', ['name' => str_repeat('x', 101)])->assertStatus(422);
    foreach ([['min_qty' => 10], ['min_qty' => 0], ['unit_price' => -1], ['unit_price' => 1.5], ['product_id' => 999_999]] as $bad) {
        $add($bad)->assertStatus(422);
    }
    $other = PriceListItem::factory()->create();
    ($this->as)($this->admin, 'PUT', "{$l}/items/{$other->id}", ['unit_price' => 1])->assertNotFound();
    ($this->as)($this->admin, 'DELETE', "{$l}/items/{$other->id}")->assertNotFound();
    foreach ([['GET', 'price-lists/999999/items', []], ['PUT', 'price-lists/999999', ['name' => 'x', 'is_active' => true]], ['POST', 'price-lists/999999/items', ['product_id' => $this->p->id, 'min_qty' => 1, 'unit_price' => 1]]] as [$m, $u, $b]) {
        ($this->as)($this->admin, $m, $u, $b)->assertNotFound();
    }
    expect(PriceListItem::query()->count())->toBe(3);
});

it('adds a product through the action only for an admin, whoever calls it', function () {
    app(CreateProduct::class)->handle(Product::factory()->raw(), $this->manager);
})->throws(AuthorizationException::class);
