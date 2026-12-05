<?php

declare(strict_types=1);

use App\Actions\Invoices\InvoiceAccess;
use App\Actions\Orders\OrderAccess;
use App\Auth\Permission;
use App\Auth\Role;
use App\Auth\RolePermissions;
use App\Domain\Money;
use App\Domain\Orders\OrderStatus;
use App\Domain\Returns\ReturnStatus;
use App\Domain\Stock\MovementType;
use App\Domain\Transfers\TransferStatus;
use App\Http\Middleware\EnsureActiveUser;
use App\Models\Customer;
use App\Models\ImportRun;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\OrderLine;
use App\Models\OrderReturn;
use App\Models\OrderReturnLine;
use App\Models\PickList;
use App\Models\PickListLine;
use App\Models\PriceList;
use App\Models\PriceListItem;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\StockTransfer;
use App\Models\StockTransferLine;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route as Router;
use Illuminate\Testing\TestResponse;

/** Everything one company owns, in one warehouse. */
function company(Warehouse $wh, OrderStatus $status = OrderStatus::Shipped): array
{
    $rep = User::factory()->create(['role' => Role::SalesRep]);
    $customer = Customer::factory()->create(['sales_rep_id' => $rep->id, 'name' => 'Secret Sari-sari '.$rep->id]);
    $order = Order::factory()->create(['customer_id' => $customer->id, 'warehouse_id' => $wh->id, 'status' => $status, 'number' => 'SO-SECRET-'.$rep->id]);
    $order->forceFill(['total' => Money::centavos(987_654), 'submitted_at' => '2026-01-02 03:04:05'])->save(); // as the lifecycle leaves a shipped order
    $line = OrderLine::factory()->create(['order_id' => $order->id]);
    $list = PickList::factory()->create(['order_id' => $order->id, 'warehouse_id' => $wh->id]);
    $pickLine = PickListLine::factory()->create(['pick_list_id' => $list->id, 'order_line_id' => $line->id]);
    $invoice = Invoice::factory()->create(['order_id' => $order->id]);
    $movement = StockMovement::query()->create(['product_id' => $line->product_id, 'warehouse_id' => $wh->id, 'qty' => 1, 'type' => MovementType::Receipt, 'created_by' => $rep->id, 'created_at' => now()]);
    $item = PriceListItem::factory()->create();
    $transfer = StockTransfer::query()->create(['number' => 'TR-SECRET-'.$rep->id, 'from_warehouse_id' => $wh->id, 'to_warehouse_id' => Warehouse::factory()->create()->id, 'status' => TransferStatus::Open, 'created_by' => $rep->id]);
    StockTransferLine::query()->create(['stock_transfer_id' => $transfer->id, 'product_id' => $line->product_id, 'qty' => 1]);
    $return = OrderReturn::query()->create(['number' => 'RET-SECRET-'.$rep->id, 'order_id' => $order->id, 'warehouse_id' => $wh->id, 'status' => ReturnStatus::Pending, 'reason' => 'x', 'recorded_by' => $rep->id]);
    OrderReturnLine::query()->create(['order_return_id' => $return->id, 'product_id' => $line->product_id, 'qty' => 1]);
    $import = ImportRun::query()->create(['type' => 'products', 'file_path' => 'imports/secret.csv', 'status' => 'pending', 'created_by' => $rep->id]);

    return [
        'rep' => $rep, 'customer' => $customer, 'order' => $order, 'list' => $list, 'line' => $pickLine, 'invoice' => $invoice, 'movement' => $movement, 'product' => $line->product, 'priceList' => $item->price_list_id, 'item' => $item, 'warehouse' => $wh, 'transfer' => $transfer, 'orderReturn' => $return, 'importRun' => $import, 'user' => $rep,
        'buyer' => User::factory()->create(['role' => Role::Customer, 'customer_id' => $customer->id]),
        'picker' => User::factory()->create(['role' => Role::Warehouse, 'warehouse_id' => $wh->id]),
    ];
}

beforeEach(function () {
    $this->a = company(Warehouse::factory()->create());
    $this->b = company(Warehouse::factory()->create());
    $this->as = function (User $user, string $method, string $uri, array $body = []): TestResponse {
        app('auth')->forgetGuards();

        return $this->actingAs($user, 'sanctum')->json($method, '/'.ltrim($uri, '/'), $body);
    };
    // Valid for every endpoint, so nothing is refused before the scope is checked.
    $this->body = ['version' => 1, 'lines' => [['product_id' => $this->b['line']->orderLine->product_id, 'qty' => 1]], 'reason' => 'x', 'user_id' => $this->b['picker']->id, 'barcode' => 'x', 'qty' => 1, 'sku' => 'x', 'name' => 'x', 'unit' => 'pc', 'base_price' => 1, 'reorder_point' => 1, 'is_active' => true, 'unit_price' => 1, 'min_qty' => 5, 'product_id' => $this->b['line']->orderLine->product_id, 'warehouse_id' => $this->b['warehouse']->id, 'code' => 'x', 'credit_limit' => 1, 'payment_terms_days' => 30];
    $this->uri = fn (Route $r, array $ids): string => preg_replace_callback('/\{(\w+)\}/', fn (array $m): string => (string) (is_object($ids[$m[1]]) ? $ids[$m[1]]->id : $ids[$m[1]]), $r->uri());
    $this->snapshot = fn (): array => array_map(fn (string $t) => DB::table($t)->orderBy('id')->get()->map(fn ($r) => (array) $r)->all(), ['orders', 'order_lines', 'pick_lists', 'pick_list_lines', 'invoices', 'audit_logs', 'customers', 'stock_transfers', 'stock_transfer_lines', 'order_returns', 'order_return_lines']);
});

/** @return list<Route> */
function apiRoutes(): array
{
    return array_values(array_filter(iterator_to_array(Router::getRoutes()), fn (Route $r) => str_starts_with($r->uri(), 'api/v1') && str_starts_with((string) $r->getName(), 'v1.')));
}

it("T8: answers 404 when customer A requests customer B's order by id, and leaks nothing", function () {
    $response = ($this->as)($this->a['buyer'], 'GET', "api/v1/orders/{$this->b['order']->id}");
    $response->assertNotFound()->assertJsonPath('detail', 'No such resource.');

    expect($response->getContent())->not->toContain('SECRET')->not->toContain('Secret')->not->toContain('987')
        ->and($response->json())->toBe(($this->as)($this->a['buyer'], 'GET', 'api/v1/orders/99999999')->json());
});

it('answers 404, exactly as for an id that does not exist, on every endpoint for every outsider', function (string $who) {
    $user = $this->a[$who];
    $missing = ['order' => 99_999_999, 'invoice' => 99_999_999, 'list' => 99_999_999, 'line' => 99_999_999, 'customer' => 99_999_999, 'movement' => 99_999_999, 'product' => 99_999_999, 'priceList' => 99_999_999, 'item' => 99_999_999, 'warehouse' => 99_999_999, 'transfer' => 99_999_999, 'orderReturn' => 99_999_999, 'importRun' => 99_999_999, 'user' => 99_999_999];
    $before = ($this->snapshot)();
    $checked = [];

    foreach (apiRoutes() as $route) {
        if ($route->parameterNames() === [] || $route->getName() === 'v1.products.by-barcode' // the catalog is everyone's
            || $route->getName() === 'v1.invoices.pdf.file') { // 403 to anyone without a valid signature, whatever the id (InvoicePdfTest)
            continue;
        }
        // Not anyone's in particular: closed to outsiders by role, before the id is looked at.
        $byRole = array_intersect(['product', 'priceList', 'warehouse', 'user', 'importRun'], $route->parameterNames()) !== [] || ($who === 'rep' && in_array('movement', $route->parameterNames(), true));
        expect(array_diff($route->parameterNames(), array_keys($missing)))->toBe([], "{$route->uri()}: add its record to company()");

        foreach (array_diff($route->methods(), ['HEAD']) as $method) {
            $real = ($this->as)($user, $method, ($this->uri)($route, $this->b), $this->body);
            $none = ($this->as)($user, $method, ($this->uri)($route, $missing), $this->body);
            expect($real->status())->toBe($byRole ? 403 : 404, "{$who} {$method} {$route->uri()}");
            if (! in_array('movement', $route->parameterNames(), true) || $who !== 'rep') { // a rep may see movements, so a 403 gives nothing away
                expect($real->json())->toBe($none->json());
            }
            $checked[] = $method.' '.$route->uri();
        }
    }

    expect(count($checked))->toBeGreaterThanOrEqual(28)->and(($this->snapshot)())->toBe($before);
})->with(['buyer', 'rep', 'picker']);

it('lists nothing of anyone else, on every list', function (string $who) {
    $lists = 0;

    foreach (apiRoutes() as $route) {
        // The returnable lookup isn't a list: it finds one order by number, and ReturnTest checks it stays in the warehouse.
        if ($route->parameterNames() !== [] || ! in_array('GET', $route->methods(), true) || in_array($route->getName(), ['v1.meta', 'v1.me', 'v1.me.credit', 'v1.returns.returnable'], true)) {
            continue;
        }
        foreach (['', "?customer_id={$this->b['customer']->id}"] as $query) {
            $response = ($this->as)($this->a[$who], 'GET', $route->uri().$query);
            expect($response->status())->toBeIn($query === '' ? [200, 403] : [200, 403, 422], $route->uri())
                ->and($response->getContent())->not->toContain($this->b['order']->number)->not->toContain($this->b['customer']->name)->not->toContain($this->b['invoice']->number);
        }
        $lists++;
    }

    expect($lists)->toBeGreaterThanOrEqual(8);
})->with(['buyer', 'rep', 'picker']);

it('shows their own records to each of them, so the checks above mean something', function () {
    foreach (['buyer', 'rep'] as $who) {
        ($this->as)($this->a[$who], 'GET', "api/v1/orders/{$this->a['order']->id}")->assertOk();
        ($this->as)($this->a[$who], 'GET', "api/v1/invoices/{$this->a['invoice']->id}")->assertOk();
        expect(($this->as)($this->a[$who], 'GET', 'api/v1/orders')->json('data.*.id'))->toBe([$this->a['order']->id]);
    }
    ($this->as)($this->a['picker'], 'GET', "api/v1/pick-lists/{$this->a['list']->id}")->assertOk();
});

it('lets staff with no customer scope see everything', function (Role $role) {
    $user = User::factory()->create(['role' => $role]);
    expect(($this->as)($user, 'GET', 'api/v1/orders')->json('data.*.id'))->toBe([$this->b['order']->id, $this->a['order']->id])
        ->and(($this->as)($user, 'GET', 'api/v1/invoices')->json('data'))->toHaveCount(2)
        ->and(($this->as)($user, 'GET', 'api/v1/pick-lists')->json('data'))->toHaveCount(2);
})->with([Role::Admin, Role::SalesManager]);

it('protects every endpoint with a login, except the ones meant to be open', function () {
    $open = ['v1.meta', 'v1.auth.login', 'v1.auth.tokens.store', 'v1.invoices.pdf.file']; // the last opens by its signature

    foreach (apiRoutes() as $route) {
        $middleware = $route->gatherMiddleware();
        $guarded = in_array('auth:sanctum', $middleware, true) && in_array(EnsureActiveUser::class, $middleware, true);
        expect($guarded)->toBe(! in_array($route->getName(), $open, true), $route->uri());
    }
});

it('names every API route, so the checks here see it', function () {
    $unnamed = array_filter(iterator_to_array(Router::getRoutes()), fn (Route $r) => str_starts_with($r->uri(), 'api/v1') && ! str_starts_with((string) $r->getName(), 'v1.'));
    expect(array_map(fn (Route $r) => $r->uri(), $unnamed))->toBe([]);
});

// --- the global scope, on its own: queries that forget the access classes

it('limits every query of a logged-in customer user to their company', function () {
    Auth::setUser($this->a['buyer']);

    expect(Order::query()->pluck('id')->all())->toBe([$this->a['order']->id])
        ->and(Invoice::query()->pluck('id')->all())->toBe([$this->a['invoice']->id])
        ->and(Customer::query()->pluck('id')->all())->toBe([$this->a['customer']->id])
        ->and(Order::query()->find($this->b['order']->id))->toBeNull()
        ->and(Invoice::query()->whereKey($this->b['invoice']->id)->orWhere('id', $this->b['invoice']->id)->exists())->toBeFalse()
        ->and(Order::query()->where('id', 0)->orWhere('id', $this->b['order']->id)->exists())->toBeFalse()
        ->and($this->b['list']->order()->first())->toBeNull()
        ->and(Order::query()->whereHas('customer', fn ($q) => $q->where('id', $this->b['customer']->id))->exists())->toBeFalse();
    expect(Order::query()->whereKey($this->b['order']->id)->update(['number' => 'x']))->toBe(0);
});

it('limits nobody else, and nothing when no one is logged in', function () {
    foreach ([null, $this->a['rep'], $this->a['picker'], User::factory()->create()] as $user) {
        app('auth')->forgetGuards();
        if ($user !== null) {
            Auth::setUser($user);
        }
        expect([Order::query()->count(), Invoice::query()->count(), Customer::query()->count()])->toBe([2, 2, 2]);
    }
});

// --- the order list

it('lists orders newest first, filtered, a page at a time, with no lines', function () {
    $more = [];
    foreach ([OrderStatus::Draft, OrderStatus::Approved, OrderStatus::Approved] as $status) {
        $more[] = Order::factory()->create(['customer_id' => $this->a['customer']->id, 'status' => $status])->id;
    }
    $get = fn (string $query) => ($this->as)($this->a['buyer'], 'GET', "api/v1/orders?{$query}");
    $ids = fn (string $query) => $get($query)->assertOk()->json('data.*.id');
    $first = $this->a['order']->id;

    expect($ids(''))->toBe([$more[2], $more[1], $more[0], $first])->and($ids('status=approved'))->toBe([$more[2], $more[1]])
        ->and($ids("customer_id={$this->a['customer']->id}"))->toHaveCount(4)->and($ids("customer_id={$this->b['customer']->id}"))->toBe([]);
    $page = $get('limit=3');
    expect($page->json('data.*.id'))->toBe([$more[2], $more[1], $more[0]])->and($ids('limit=3&cursor='.$page->json('meta.next_cursor')))->toBe([$first]);
    expect($get('status=shipped')->json('data.0'))->toBe(['id' => $first, 'number' => $this->a['order']->number, 'customer_id' => $this->a['customer']->id, 'customer_name' => $this->a['customer']->name,
        'status' => 'shipped', 'total' => ['amount' => 987_654, 'formatted' => '₱9,876.54'], 'placed_by' => $this->a['order']->placed_by, 'submitted_at' => '2026-01-02T03:04:05Z'])
        ->and($get('status=draft')->json('data.0.total'))->toBeNull();
    foreach (['status=lost', 'limit=0', 'limit=101', 'customer_id=x', 'cursor=x'] as $bad) {
        $get($bad)->assertStatus(422);
    }
    ($this->as)($this->a['picker'], 'GET', 'api/v1/orders')->assertForbidden();
});

it('asks the database the same number of questions however many orders it lists', function () {
    $count = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        ($this->as)($this->a['rep'], 'GET', 'api/v1/orders')->assertOk();

        return count(DB::getQueryLog());
    };
    $one = $count();
    Order::factory()->count(5)->create(['customer_id' => $this->a['customer']->id]);
    expect($count())->toBe($one);
});

it('scopes by the actor even when nobody is logged in, as in a command or a job', function () {
    foreach (['buyer', 'rep'] as $who) {
        app('auth')->forgetGuards();
        expect(app(OrderAccess::class)->visible($this->a[$who])->pluck('id')->all())->toBe([$this->a['order']->id])
            ->and(app(InvoiceAccess::class)->visible($this->a[$who])->pluck('id')->all())->toBe([$this->a['invoice']->id]);
    }
});

it('allows each role exactly what the matrix says, whatever it can see', function (string $model, string $ability, array $permissions) {
    foreach (Role::cases() as $role) {
        $user = new User;
        $user->forceFill(['role' => $role]);
        $expected = array_filter($permissions, fn (Permission $p) => RolePermissions::allows($role, $p)) !== [];
        expect(Gate::forUser($user)->allows($ability, $model))->toBe($expected, "{$role->value} {$ability}");
    }
})->with([
    [Order::class, 'viewAny', [Permission::OrdersView]],
    [Order::class, 'view', [Permission::OrdersView]],
    [Order::class, 'create', [Permission::OrdersCreate]],
    [Order::class, 'update', [Permission::OrdersCreate]],
    [Order::class, 'submit', [Permission::OrdersSubmit]],
    [Order::class, 'decide', [Permission::OrdersApprove]],
    [Order::class, 'cancel', [Permission::OrdersCancelAny, Permission::OrdersCancelOwn]],
    [Order::class, 'fulfil', [Permission::OrdersPackShip]],
    [Order::class, 'invoice', [Permission::OrdersInvoice]],
    [PickList::class, 'viewAny', [Permission::PickListsWork, Permission::PickListsAssign]],
    [PickList::class, 'view', [Permission::PickListsWork, Permission::PickListsAssign]],
    [PickList::class, 'work', [Permission::PickListsWork]],
    [PickList::class, 'assign', [Permission::PickListsAssign]],
    [Invoice::class, 'viewAny', [Permission::InvoicesView]],
    [Invoice::class, 'view', [Permission::InvoicesView]],
    [Invoice::class, 'markPaid', [Permission::InvoicesMarkPaid]],
    [Invoice::class, 'unmarkPaid', [Permission::InvoicesUnmarkPaid]],
    [Invoice::class, 'void', [Permission::InvoicesVoid]],
    [Product::class, 'viewAny', [Permission::CatalogView]],
    [Product::class, 'view', [Permission::CatalogView]],
    [Product::class, 'create', [Permission::CatalogManage]],
    [Product::class, 'update', [Permission::CatalogManage]],
    [PriceList::class, 'viewAny', [Permission::PriceListsManage]],
    [PriceList::class, 'manage', [Permission::PriceListsManage]],
    [StockMovement::class, 'viewAny', [Permission::StockView]],
    [StockMovement::class, 'receive', [Permission::StockReceive]],
    [StockMovement::class, 'count', [Permission::StockCount]],
    [StockMovement::class, 'adjust', [Permission::StockAdjust]],
    [Customer::class, 'viewAny', [Permission::CustomersView]],
    [Customer::class, 'view', [Permission::CustomersView]],
    [Customer::class, 'manage', [Permission::CustomersManage]],
    [Customer::class, 'hold', [Permission::CustomersHold]],
    [User::class, 'manage', [Permission::UsersManage]],
]);

it('shows warehouse staff no price or money on any endpoint they can read', function () {
    $read = 0;
    foreach (apiRoutes() as $route) {
        if (! in_array('GET', $route->methods(), true) || $route->getName() === 'v1.meta') {
            continue;
        }
        $response = ($this->as)($this->a['picker'], 'GET', ($this->uri)($route, [...$this->a, 'code' => $this->a['product']->barcode]));
        if ($response->status() === 200 && $route->getName() !== 'v1.me') {
            expect($response->getContent())->not->toMatch('/price|total|amount|tiers|credit|₱/i', $route->uri());
            $read++;
        }
    }
    expect($read)->toBeGreaterThanOrEqual(6);
});
