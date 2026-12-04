<?php

declare(strict_types=1);

use App\Actions\Invoices\UnmarkInvoicePaid;
use App\Actions\Stock\ReceiveStock;
use App\Domain\Invoices\InvoiceStatus;
use App\Domain\Orders\OrderStatus;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\PriceList;
use App\Models\Product;
use App\Models\User;
use App\Support\Stock\StockReconciler;
use Database\Seeders\DemoCatalogSeeder;
use Database\Seeders\DemoCustomerSeeder;
use Database\Seeders\DemoHistorySeeder;
use Database\Seeders\DemoReturnSeeder;
use Database\Seeders\DemoTransferSeeder;
use Database\Seeders\DemoUserSeeder;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    app()->detectEnvironment(fn () => 'local');
    config(['app.demo_password' => 'demo-test-pass']);
    $this->seedOnly = fn (string ...$seeders) => array_map(fn (string $s) => app($s)->setContainer(app())->__invoke(), $seeders);
    $this->run = fn () => ($this->seedOnly)(DemoUserSeeder::class, DemoCatalogSeeder::class, DemoCustomerSeeder::class); // the history has its own tests
    $this->state = fn () => array_map(fn (string $t) => DB::table($t)->count(), ['users' => 'users', 'customers' => 'customers', 'products' => 'products', 'levels' => 'stock_levels', 'movements' => 'stock_movements', 'items' => 'price_list_items', 'lists' => 'price_lists', 'warehouses' => 'warehouses', 'audit' => 'audit_logs']);
});

it('seeds realistic data whose stock the ledger explains, and repeats without changing it', function () {
    ($this->run)();
    $first = ($this->state)();

    expect($first)->toMatchArray(['users' => 9, 'customers' => 40, 'products' => 320, 'levels' => 640, 'lists' => 3, 'warehouses' => 2])
        ->and(app(StockReconciler::class)->drift())->toBe([])
        ->and(DB::table('stock_levels')->sum('on_hand'))->toBeGreaterThan(50_000)
        ->and(DB::table('stock_movements')->where('type', '<>', 'receipt')->count())->toBe(0);

    // Something to show on every screen: sold out, low, on hold, inactive, no price list, three reps.
    $main = DB::table('warehouses')->where('code', 'MAIN')->value('id');
    $south = DB::table('warehouses')->where('code', 'SOUTH')->value('id');
    $levels = DB::table('stock_levels')->join('products', 'products.id', '=', 'product_id')->where('warehouse_id', $main);
    $soldOut = (clone $levels)->where('on_hand', 0)->pluck('product_id');
    expect((clone $levels)->where('on_hand', 0)->count())->toBe(13)
        ->and((clone $levels)->where('on_hand', '>', 0)->whereColumn('on_hand', '<', 'reorder_point')->count())->toBeGreaterThan(20)
        ->and(Customer::query()->where('is_on_hold', true)->count())->toBe(2)
        ->and(Customer::query()->where('is_active', false)->count())->toBe(1)
        ->and(Customer::query()->whereNull('price_list_id')->count())->toBe(9)
        ->and(Customer::query()->whereNull('sales_rep_id')->count())->toBe(0)
        ->and(Customer::query()->distinct()->count('sales_rep_id'))->toBe(3);

    // The south warehouse: a third of the range plus what the main one has sold out of, a quarter of the customers, its own picker.
    expect(DB::table('stock_levels')->where('warehouse_id', $south)->where('on_hand', '>', 0)->count())->toBeGreaterThan(100)
        ->and(DB::table('stock_levels')->where('warehouse_id', $south)->whereIn('product_id', $soldOut)->where('on_hand', '>', 0)->count())->toBe(13)
        ->and(Customer::query()->where('warehouse_id', $south)->count())->toBe(10)
        ->and(Customer::query()->whereNull('warehouse_id')->count())->toBe(0)
        ->and(Customer::query()->where('code', 'C001')->value('warehouse_id'))->toEqual($south)
        ->and(User::query()->where('email', 'warehouse2@suki.test')->value('warehouse_id'))->toEqual($south);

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

it('seeds one transfer in each state worth showing, once', function () {
    $this->travelTo('2026-12-02 15:00:00');
    ($this->run)();
    ($this->seedOnly)(DemoTransferSeeder::class);
    $statuses = fn () => DB::table('stock_transfers')->orderBy('id')->pluck('status')->all();

    expect($statuses())->toBe(['received', 'in_transit', 'open'])
        ->and(DB::table('stock_transfer_lines')->whereNotNull('lost_reason')->count())->toBe(1)
        ->and(DB::table('stock_transfers')->orderBy('id')->pluck('created_at')->map(fn ($d) => substr((string) $d, 0, 10))->all())->toBe(['2026-11-27', '2026-11-30', '2026-12-02'])
        ->and(now()->toDateTimeString())->toBe('2026-12-02 15:00:00')
        ->and(app(StockReconciler::class)->drift())->toBe([]);
    ($this->seedOnly)(DemoTransferSeeder::class);
    expect($statuses())->toHaveCount(3);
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

it('seeds six months of history that obeys every rule, resumes, and repeats without changing it', function () {
    DemoHistorySeeder::$orders = 90;
    $history = fn () => ($this->seedOnly)(DemoHistorySeeder::class);
    $counts = fn () => array_map(fn (string $t) => DB::table($t)->count(), ['orders', 'order_lines', 'invoices', 'stock_movements', 'pick_lists', 'audit_logs', 'number_sequences']);
    $this->travelTo('2026-12-01 03:00:00');
    ($this->run)();
    $stock = fn () => DB::table('stock_levels')->orderBy('product_id')->pluck('on_hand')->map(fn ($v): int => (int) $v)->sum();
    $opening = $stock();

    // Interrupted twice, at awkward moments: in the middle of one event's work.
    foreach (['pick_list.picked' => 60, 'order.shipped' => 40] as $action => $times) {
        $left = $times;
        $stop = true;
        DB::listen(function ($query) use (&$left, &$stop, $action): void {
            if ($stop && in_array($action, $query->bindings, true) && --$left === 0) {
                $stop = false;
                throw new RuntimeException('interrupted');
            }
        });
        expect($history)->toThrow(RuntimeException::class, 'interrupted');
        $stop = false;
        expect(now()->toDateTimeString())->toBe('2026-12-01 03:00:00')->and(app(StockReconciler::class)->drift())->toBe([]);
    }
    $this->travelTo('2026-12-02 03:00:00'); // finished the next day: the story still ends when it began
    $history();
    expect(DB::table('orders')->count())->toBe(90)->and(app(StockReconciler::class)->drift())->toBe([]);

    // Every status, and dates spread over six months, in order.
    $statuses = DB::table('orders')->selectRaw('status, COUNT(*) AS n')->groupBy('status')->pluck('n', 'status')->map(fn ($v): int => (int) $v)->all();
    expect(array_diff(array_column(OrderStatus::cases(), 'value'), array_keys($statuses)))->toBe([])
        ->and($statuses['invoiced'])->toBeGreaterThan(45)->and($statuses['rejected'])->toBeLessThan(12);
    $dates = DB::table('orders')->orderBy('number')->pluck('created_at')->all();
    expect($dates)->toBe(collect($dates)->sort()->values()->all())->and($dates[0])->toStartWith('2026-06-02')->and(end($dates))->toBeLessThan('2026-12-01 03:00:00');
    $issued = DB::table('invoices')->orderBy('number')->pluck('issued_at')->all();
    expect($issued)->toBe(collect($issued)->sort()->values()->all());

    expect(DB::table('orders')->distinct()->count('customer_id'))->toBe(39) // everyone active has ordered
        ->and(DB::table('orders')->whereNotNull('submitted_at')->whereNotNull('approved_at')->whereNull('approved_by')->count())->toBeGreaterThan(45); // most need no manager

    // Both warehouses served orders, each picked by its own staff.
    $south = DB::table('warehouses')->where('code', 'SOUTH')->value('id');
    expect(DB::table('orders')->where('warehouse_id', $south)->whereNotNull('shipped_at')->count())->toBeGreaterThan(5)
        ->and(DB::table('pick_lists')->join('users', 'users.id', '=', 'pick_lists.assigned_to')->whereColumn('users.warehouse_id', '<>', 'pick_lists.warehouse_id')->count())->toBe(0);

    // Paid, open, overdue and void invoices to show; one live invoice per invoiced order, for its total.
    $invoices = Invoice::query()->with('order')->get();
    foreach (InvoiceStatus::cases() as $status) {
        expect($invoices->filter(fn (Invoice $i) => $i->status() === $status))->not->toBeEmpty($status->value);
    }
    $live = $invoices->whereNull('voided_at');
    expect($live->pluck('order_id')->duplicates())->toBeEmpty()->and($live)->toHaveCount($statuses['invoiced']);
    foreach ($live as $i) {
        expect($i->amount->centavos)->toBe($i->order->total->centavos)->and($i->order->status)->toBe(OrderStatus::Invoiced);
    }
    expect($stock() - $opening)->toBeLessThan(2_000);

    // Payments were recorded in date order too, so each credit decision saw that day's debts.
    $paid = DB::table('audit_logs')->where('action', 'invoice.paid')->orderBy('id')->pluck('created_at')->all();
    expect($paid)->toBe(collect($paid)->sort()->values()->all())->and(count($paid))->toBeGreaterThan(20);

    // A second run changes nothing, even where a visitor undid something.
    app(UnmarkInvoicePaid::class)->handle($invoices->whereNotNull('paid_at')->first()->id, User::query()->where('email', 'admin@suki.test')->sole());
    $before = [$counts(), $statuses];
    $history();
    expect($counts())->toBe($before[0]);

    // Returns of goods the history shipped: one rejected, two waiting. None moves stock.
    $onHand = $stock();
    ($this->seedOnly)(DemoReturnSeeder::class);
    $returns = DB::table('order_returns')->orderBy('id')->get();
    expect($returns->pluck('status')->all())->toBe(['rejected', 'pending', 'pending'])
        ->and($returns->pluck('created_at')->map(fn ($d) => substr((string) $d, 0, 10))->all())->toBe(['2026-11-26', '2026-11-30', '2026-12-02'])
        ->and($returns->pluck('order_id')->unique())->toHaveCount(3)
        ->and($stock())->toBe($onHand)
        ->and(now()->toDateTimeString())->toBe('2026-12-02 03:00:00');
    foreach ($returns as $return) {
        expect(DB::table('orders')->where('id', $return->order_id)->value('shipped_at'))->toBeLessThan((string) $return->created_at);
    }
    ($this->seedOnly)(DemoReturnSeeder::class);
    expect(DB::table('order_returns')->count())->toBe(3);
});
