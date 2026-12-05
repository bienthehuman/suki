<?php

declare(strict_types=1);

use App\Actions\Catalog\CreateProduct;
use App\Actions\Catalog\CreateWarehouse;
use App\Actions\Invoices\InvoiceOrder;
use App\Actions\Invoices\MarkInvoicePaid;
use App\Actions\Invoices\UnmarkInvoicePaid;
use App\Actions\Invoices\VoidInvoice;
use App\Actions\Orders\CancelOrder;
use App\Actions\Orders\CreateDraftOrder;
use App\Actions\Orders\PackOrder;
use App\Actions\Orders\ShipOrder;
use App\Actions\Orders\SubmitOrder;
use App\Actions\Orders\UnpackOrder;
use App\Actions\PickLists\AssignPickList;
use App\Actions\PickLists\RecordPick;
use App\Actions\Returns\RecordReturn;
use App\Actions\Returns\RejectReturn;
use App\Actions\Stock\PostStockMovement;
use App\Auth\Role;
use App\Domain\Money;
use App\Domain\Stock\MovementType;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\PickList;
use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    $this->admin = User::factory()->create(['role' => Role::Admin, 'name' => 'Ada Admin']);
    $this->manager = User::factory()->create(['role' => Role::SalesManager, 'name' => 'Mila Manager']);
    $this->rep = User::factory()->create(['role' => Role::SalesRep, 'name' => 'Rex Rep']);
    $this->wh = app(CreateWarehouse::class)->handle(['code' => 'w1', 'name' => 'One'], $this->admin);
    $this->picker = User::factory()->create(['role' => Role::Warehouse, 'warehouse_id' => $this->wh->id, 'name' => 'Pia Picker']);
    $this->customer = Customer::factory()->create(['sales_rep_id' => $this->rep->id, 'credit_limit' => Money::centavos(10_000_000)]);
    $this->buyer = User::factory()->create(['role' => Role::Customer, 'customer_id' => $this->customer->id, 'name' => 'Bea Buyer']);
    $this->product = app(CreateProduct::class)->handle([...Product::factory()->raw(), 'base_price' => Money::centavos(1_000)], $this->admin);
    app(PostStockMovement::class)->handle($this->product->id, $this->wh->id, 100, MovementType::Receipt, $this->admin);
    $this->as = function (User $user, string $method, string $uri): TestResponse {
        app('auth')->forgetGuards();

        return $this->actingAs($user, 'sanctum')->json($method, "/api/v1/{$uri}");
    };

    /** The whole story, through the real actions: placed, picked, unpacked once, shipped, invoiced, paid, unpaid, voided, re-invoiced, and a rejected return. */
    $this->story = function (): Order {
        $order = app(CreateDraftOrder::class)->handle($this->customer->id, [$this->product->id => 3], $this->buyer);
        app(SubmitOrder::class)->handle($order->id, 1, $this->buyer);
        $list = PickList::query()->where('order_id', $order->id)->sole();
        app(AssignPickList::class)->handle($list->id, $this->picker->id, $this->manager);
        app(RecordPick::class)->handle($list->id, $list->lines()->sole()->id, $this->product->barcode, 3, $this->picker);
        app(PackOrder::class)->handle($order->id, $this->picker);
        app(UnpackOrder::class)->handle($order->id, $this->picker);
        app(PackOrder::class)->handle($order->id, $this->picker);
        app(ShipOrder::class)->handle($order->id, $this->picker);
        $first = app(InvoiceOrder::class)->handle($order->id, $this->manager);
        app(MarkInvoicePaid::class)->handle($first->id, $this->manager);
        app(UnmarkInvoicePaid::class)->handle($first->id, $this->admin);
        app(VoidInvoice::class)->handle($first->id, 'Wrong address', $this->admin);
        app(InvoiceOrder::class)->handle($order->id, $this->manager);
        $return = app(RecordReturn::class)->handle($order->id, [$this->product->id => 1], 'Dented', $this->picker);
        app(RejectReturn::class)->handle($return->id, 'Dent was there before', $this->manager);

        return $order->refresh();
    };
});

it("tells a manager an order's whole story, oldest first, without the audit rows' raw data", function () {
    $order = ($this->story)();
    $invoices = Invoice::query()->where('order_id', $order->id)->orderBy('id')->pluck('number')->all();

    $events = ($this->as)($this->manager, 'GET', "orders/{$order->id}/history")->assertOk()->json('data');
    $brief = array_map(fn (array $e) => [$e['action'], $e['actor_name'], $e['from'], $e['to'], $e['reason'], $e['reference']], $events);

    expect($brief)->toBe([
        ['order.created', 'Bea Buyer', null, null, null, null],
        ['order.submitted', 'Bea Buyer', 'draft', 'approved', null, null],
        ['pick_list.assigned', 'Mila Manager', null, null, null, 'Pia Picker'],
        ['order.picking', 'Pia Picker', 'approved', 'picking', null, null],
        ['order.packed', 'Pia Picker', 'picking', 'packed', null, null],
        ['order.unpacked', 'Pia Picker', 'packed', 'picking', null, null],
        ['order.packed', 'Pia Picker', 'picking', 'packed', null, null],
        ['order.shipped', 'Pia Picker', 'packed', 'shipped', null, null],
        ['order.invoiced', 'Mila Manager', 'shipped', 'invoiced', null, $invoices[0]],
        ['invoice.paid', 'Mila Manager', null, null, null, $invoices[0]],
        ['invoice.unpaid', 'Ada Admin', null, null, null, $invoices[0]],
        ['invoice.voided', 'Ada Admin', 'invoiced', 'shipped', 'Wrong address', $invoices[0]],
        ['order.invoiced', 'Mila Manager', 'shipped', 'invoiced', null, $invoices[1]],
        ['return.recorded', 'Pia Picker', null, null, 'Dented', DB::table('order_returns')->value('number')],
        ['return.rejected', 'Mila Manager', null, null, 'Dent was there before', DB::table('order_returns')->value('number')],
    ])
        ->and(array_column($events, 'actor_role'))->toContain('sales_manager', 'warehouse', 'customer', 'admin')
        ->and(json_encode($events))->not->toContain('exposure')->not->toContain('credit_limit');
});

it('shows a customer their order without staff names, picking or returns, and a rep without returns', function () {
    $order = ($this->story)();

    $events = ($this->as)($this->buyer, 'GET', "orders/{$order->id}/history")->assertOk()->json('data');
    expect(array_column($events, 'action'))->not->toContain('pick_list.assigned')->not->toContain('return.recorded')->not->toContain('return.rejected')
        ->and(array_values(array_unique(array_filter(array_column($events, 'actor_name')))))->toBe(['Bea Buyer']) // their own colleague by name
        ->and(collect($events)->firstWhere('action', 'order.shipped'))->toMatchArray(['actor_name' => null, 'actor_role' => 'warehouse']);

    $rep = array_column(($this->as)($this->rep, 'GET', "orders/{$order->id}/history")->assertOk()->json('data'), 'action');
    expect($rep)->toContain('pick_list.assigned')->not->toContain('return.recorded');
    expect(array_column(($this->as)($this->admin, 'GET', "orders/{$order->id}/history")->json('data'), 'action'))->toContain('return.rejected');
});

it("gives a cancelled order's reason, and 404 to anyone who can't see the order", function () {
    $order = app(CreateDraftOrder::class)->handle($this->customer->id, [$this->product->id => 1], $this->rep);
    app(SubmitOrder::class)->handle($order->id, 1, $this->rep);
    app(CancelOrder::class)->handle($order->id, 'Ordered twice', $this->rep);

    expect(($this->as)($this->rep, 'GET', "orders/{$order->id}/history")->json('data.2'))->toMatchArray(['action' => 'order.cancelled', 'from' => 'approved', 'to' => 'cancelled', 'reason' => 'Ordered twice']);
    foreach ([$this->picker, User::factory()->create(['role' => Role::Customer, 'customer_id' => Customer::factory()->create()->id])] as $outsider) {
        ($this->as)($outsider, 'GET', "orders/{$order->id}/history")->assertNotFound();
    }
});

it('lists the raw log for admins only, newest first, filtered by record, actor or action', function () {
    $order = ($this->story)();
    $all = fn (string $query = '') => ($this->as)($this->admin, 'GET', 'audit-logs?limit=100'.$query)->assertOk()->json('data');

    $first = $all()[0];
    expect($first['id'])->toBe((int) DB::table('audit_logs')->max('id'))
        ->and($first)->toHaveKeys(['action', 'subject_type', 'subject_id', 'actor_id', 'actor_name', 'before', 'after', 'ip', 'user_agent', 'created_at']);

    $mine = $all("&subject_type=order&subject_id={$order->id}");
    expect(array_unique(array_column($mine, 'subject_type')))->toBe(['order'])
        ->and(collect($mine)->firstWhere('action', 'order.submitted')['after'])->toHaveKeys(['exposure', 'credit_limit']); // admins see the raw row

    expect(array_unique(array_column($all("&actor_id={$this->picker->id}"), 'actor_name')))->toBe(['Pia Picker'])
        ->and(array_unique(array_column($all('&action=invoice.voided'), 'action')))->toBe(['invoice.voided'])
        ->and(collect($all('&action=invoice.'))->pluck('action')->unique()->sort()->values()->all())->toBe(['invoice.created', 'invoice.paid', 'invoice.unpaid', 'invoice.voided']);

    ($this->as)($this->admin, 'GET', 'audit-logs?action=order')->assertUnprocessable();
    foreach ([$this->manager, $this->rep, $this->picker, $this->buyer] as $user) {
        ($this->as)($user, 'GET', 'audit-logs')->assertForbidden();
    }
});
