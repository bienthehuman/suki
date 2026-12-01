<?php

declare(strict_types=1);

use App\Actions\Stock\ReceiveStock;
use App\Models\Customer;
use App\Models\PriceList;
use App\Models\Product;
use App\Models\User;
use App\Support\Stock\StockReconciler;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoCatalogSeeder;
use Database\Seeders\DemoCustomerSeeder;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    app()->detectEnvironment(fn () => 'local');
    config(['app.demo_password' => 'demo-test-pass']);
    $this->run = fn () => app(DatabaseSeeder::class)->setContainer(app())->__invoke();
    $this->state = fn () => array_map(fn (string $t) => DB::table($t)->count(), ['users' => 'users', 'customers' => 'customers', 'products' => 'products', 'levels' => 'stock_levels', 'movements' => 'stock_movements', 'items' => 'price_list_items', 'lists' => 'price_lists', 'warehouses' => 'warehouses', 'audit' => 'audit_logs']);
});

it('seeds realistic data whose stock the ledger explains, and repeats without changing it', function () {
    ($this->run)();
    $first = ($this->state)();

    expect($first)->toMatchArray(['users' => 8, 'customers' => 40, 'products' => 320, 'levels' => 320, 'lists' => 3, 'warehouses' => 1])
        ->and(app(StockReconciler::class)->drift())->toBe([])
        ->and(DB::table('stock_levels')->sum('on_hand'))->toBeGreaterThan(50_000)
        ->and(DB::table('stock_movements')->where('type', '<>', 'receipt')->count())->toBe(0);

    // Something to show on every screen: sold out, low, on hold, inactive, no price list, three reps.
    $levels = DB::table('stock_levels')->join('products', 'products.id', '=', 'product_id');
    expect((clone $levels)->where('on_hand', 0)->count())->toBe(13)
        ->and((clone $levels)->where('on_hand', '>', 0)->whereColumn('on_hand', '<', 'reorder_point')->count())->toBeGreaterThan(20)
        ->and(Customer::query()->where('is_on_hold', true)->count())->toBe(2)
        ->and(Customer::query()->where('is_active', false)->count())->toBe(1)
        ->and(Customer::query()->whereNull('price_list_id')->count())->toBe(9)
        ->and(Customer::query()->whereNull('sales_rep_id')->count())->toBe(0)
        ->and(Customer::query()->distinct()->count('sales_rep_id'))->toBe(3);

    // Edits made in the demo survive a reseed.
    $product = Product::query()->where('sku', 'RICE-101')->sole();
    $product->update(['name' => 'Renamed']);
    $customer = Customer::query()->where('code', 'C002')->sole();
    $customer->forceFill(['is_on_hold' => true, 'price_list_id' => null])->save();
    app(ReceiveStock::class)->handle(User::query()->where('email', 'warehouse@suki.test')->sole()->warehouse_id, [$product->id => 1], User::query()->where('email', 'warehouse@suki.test')->sole());
    $edited = ($this->state)();
    ($this->run)();

    expect(($this->state)())->toBe($edited)->and($product->refresh()->name)->toBe('Renamed')
        ->and($customer->refresh()->is_on_hold)->toBeTrue()->and($customer->price_list_id)->toBeNull()
        ->and(app(StockReconciler::class)->drift())->toBe([]);
});

it('finishes a seed that was interrupted', function () {
    ($this->run)();
    $full = ($this->state)();
    DB::table('price_list_items')->where('min_qty', '>', 1)->delete();
    DB::table('price_list_items')->where('price_list_id', PriceList::query()->where('name', 'Retail')->value('id'))->delete();
    ($this->run)();

    expect(($this->state)()['items'])->toBe($full['items']);
});

it('has unique products with valid barcodes and sensible prices', function () {
    $data = array_column(DemoCatalogSeeder::products(), 0);

    foreach (['sku', 'barcode', 'name'] as $key) {
        expect(array_unique(array_column($data, $key)))->toHaveCount(320);
    }
    foreach ($data as $p) {
        expect(DemoCatalogSeeder::ean13(substr($p['barcode'], 0, 12)))->toBe($p['barcode'])
            ->and($p['base_price']->centavos)->toBeGreaterThan(10_000)->toBeLessThan(1_000_000);
    }

    expect(DemoCatalogSeeder::ean13('400638133393'))->toBe('4006381333931') // a known EAN-13
        ->and(array_unique(DemoCustomerSeeder::NAMES))->toHaveCount(39);
});

it('never prices a bigger quantity higher, or above the base price', function () {
    ($this->run)();
    $items = DB::table('price_list_items')->join('products', 'products.id', '=', 'product_id')->orderBy('price_list_id')->orderBy('product_id')->orderBy('min_qty')->get(['price_list_id', 'product_id', 'unit_price', 'base_price']);
    $last = null;

    foreach ($items as $i) {
        $limit = $last !== null && (int) $last->price_list_id === (int) $i->price_list_id && (int) $last->product_id === (int) $i->product_id ? (int) $last->unit_price : (int) $i->base_price;
        expect((int) $i->unit_price)->toBeLessThan($limit)->toBeGreaterThan(0);
        $last = $i;
    }
    expect($items)->toHaveCount(320 * 2 + 256 * 3 * 2);
});
