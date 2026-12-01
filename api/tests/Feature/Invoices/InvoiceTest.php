<?php

declare(strict_types=1);

use App\Actions\Credit\CreditExposure;
use App\Actions\Invoices\InvoiceOrder;
use App\Actions\Invoices\MarkInvoicePaid;
use App\Actions\Invoices\UnmarkInvoicePaid;
use App\Actions\Invoices\VoidInvoice;
use App\Auth\Role;
use App\Domain\Money;
use App\Domain\Orders\OrderStatus;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->travelTo('2026-03-10 02:00:00'); // 10:00 in Manila
    $this->admin = User::factory()->create(['role' => Role::Admin]);
    $this->manager = User::factory()->create(['role' => Role::SalesManager]);
    $this->rep = User::factory()->create(['role' => Role::SalesRep]);
    $this->wh = Warehouse::factory()->create();
    $this->picker = User::factory()->create(['role' => Role::Warehouse, 'warehouse_id' => $this->wh->id]);
    $this->customer = Customer::factory()->create(['sales_rep_id' => $this->rep->id, 'payment_terms_days' => 15]);
    $this->buyer = User::factory()->create(['role' => Role::Customer, 'customer_id' => $this->customer->id]);
    $this->as = function (User $user, string $method, string $uri, array $body = []): TestResponse {
        app('auth')->forgetGuards();

        return $this->actingAs($user, 'sanctum')->json($method, "/api/v1/{$uri}", $body);
    };
    $this->shipped = fn (int $total = 12_345, ?Customer $c = null): Order => tap(Order::factory()->create(['customer_id' => ($c ?? $this->customer)->id, 'warehouse_id' => $this->wh->id]), fn (Order $o) => $o->forceFill(['status' => OrderStatus::Shipped, 'total' => Money::centavos($total), 'subtotal' => Money::centavos($total)])->save());
    $this->bill = fn (Order $o, ?User $as = null): TestResponse => ($this->as)($as ?? $this->manager, 'POST', "orders/{$o->id}/invoice");
    $this->invoice = fn (?Order $o = null): Invoice => Invoice::query()->findOrFail(($this->bill)($o ?? ($this->shipped)())->assertCreated()->json('data.id'));
    $this->do = fn (User $user, Invoice $i, string $verb): TestResponse => ($this->as)($user, 'POST', "invoices/{$i->id}/{$verb}", ['reason' => 'because']);
    $this->problem = fn (TestResponse $r, int $status, string $slug) => $r->assertStatus($status)->assertJsonPath('type', fn (string $t) => str_ends_with($t, "/problems/{$slug}"));
    $this->exposure = fn (): int => app(CreditExposure::class)->handle($this->customer->id)->centavos;
});

it('invoices a shipped order for its total, due after the payment terms', function () {
    $o = ($this->shipped)();
    ($this->bill)($o)->assertCreated()->assertJsonPath('data.number', 'INV-2026-000001')->assertJsonPath('data.amount', ['amount' => 12_345, 'formatted' => '₱123.45'])
        ->assertJsonPath('data.due_date', '2026-03-25')->assertJsonPath('data.status', 'open')->assertJsonPath('data.order_number', $o->number)->assertJsonPath('data.customer_id', $this->customer->id);

    expect($o->refresh()->status)->toBe(OrderStatus::Invoiced)
        ->and(DB::table('audit_logs')->whereIn('action', ['invoice.created', 'order.invoiced'])->count())->toBe(2)
        ->and(($this->bill)(($this->shipped)(), $this->admin)->json('data.number'))->toBe('INV-2026-000002');
});

it("counts the due date from Manila's calendar day", function () {
    $this->travelTo('2026-03-10 16:30:00'); // already the 11th in Manila
    expect(($this->invoice)()->due_date->toDateString())->toBe('2026-03-26');
});

it('refuses to invoice twice, or an order that has not shipped', function () {
    $o = ($this->shipped)();
    ($this->invoice)($o);
    ($this->problem)(($this->bill)($o), 409, 'already-invoiced');

    foreach ([OrderStatus::Draft, OrderStatus::PendingApproval, OrderStatus::Approved, OrderStatus::Picking, OrderStatus::Packed, OrderStatus::Cancelled, OrderStatus::Rejected] as $status) {
        $o = ($this->shipped)();
        $o->update(['status' => $status]);
        ($this->problem)(($this->bill)($o), 409, 'invalid-transition');
    }
    expect(Invoice::query()->count())->toBe(1);
    expect(($this->invoice)()->number)->toBe('INV-2026-000002'); // refusals used no number
});

it('refuses a second live invoice even if the order says shipped', function () {
    $o = ($this->shipped)();
    ($this->invoice)($o);
    $o->refresh()->update(['status' => OrderStatus::Shipped]);
    ($this->problem)(($this->bill)($o), 409, 'already-invoiced');
});

it('moves the debt from the order to the invoice, and off when paid', function () {
    $o = ($this->shipped)(700);
    expect(($this->exposure)())->toBe(700);
    $i = ($this->invoice)($o);
    expect(($this->exposure)())->toBe(700);
    ($this->do)($this->manager, $i, 'mark-paid')->assertOk()->assertJsonPath('data.status', 'paid')->assertJsonPath('data.paid_at', '2026-03-10T02:00:00Z');
    expect(($this->exposure)())->toBe(0)->and((int) $i->refresh()->paid_recorded_by)->toBe($this->manager->id);
    ($this->do)($this->admin, $i, 'unmark-paid')->assertOk()->assertJsonPath('data.status', 'open')->assertJsonPath('data.paid_at', null);
    expect(($this->exposure)())->toBe(700)->and($i->refresh()->paid_recorded_by)->toBeNull();
    ($this->do)($this->admin, $i, 'void')->assertOk()->assertJsonPath('data.status', 'void')->assertJsonPath('data.void_reason', 'because');
    expect(($this->exposure)())->toBe(700)->and($o->refresh()->status)->toBe(OrderStatus::Shipped); // the order owes it again

    $again = ($this->invoice)($o);
    expect($again->number)->toBe('INV-2026-000002')->and(($this->exposure)())->toBe(700)
        ->and(DB::table('audit_logs')->where('subject_type', 'invoice')->orderBy('id')->pluck('action')->all())
        ->toBe(['invoice.created', 'invoice.paid', 'invoice.unpaid', 'invoice.voided', 'invoice.created'])
        ->and(DB::table('audit_logs')->whereIn('action', ['order.invoiced', 'order.shipped'])->orderBy('id')->pluck('action')->all())->toBe(['order.invoiced', 'order.shipped', 'order.invoiced']);
});

it('refuses each change that makes no sense, and says why', function (string $state, array $refused) {
    $i = ($this->invoice)();
    match ($state) {
        'paid' => ($this->do)($this->manager, $i, 'mark-paid')->assertOk(),
        'void' => ($this->do)($this->admin, $i, 'void')->assertOk(),
        'overdue' => $this->travelTo('2026-03-26 02:00:00'),
        default => null,
    };
    foreach ($refused as $verb) {
        $before = $i->refresh()->getAttributes();
        $response = ($this->do)($this->admin, $i, $verb);
        ($this->problem)($response, 409, 'invalid-transition');
        expect($response->json('errors.status'))->toBe($state)->and($i->refresh()->getAttributes())->toBe($before);
    }
    foreach (array_diff(['mark-paid', 'unmark-paid', 'void'], $refused) as $verb) {
        ($this->do)($this->admin, $i, $verb)->assertOk();
        break;
    }
})->with([['open', ['unmark-paid']], ['overdue', ['unmark-paid']], ['paid', ['mark-paid', 'void']], ['void', ['mark-paid', 'unmark-paid', 'void']]]);

it('is overdue the day after the due date, by the Manila calendar', function (string $utc, string $status) {
    $i = ($this->invoice)(); // due on the 25th
    $this->travelTo($utc);
    ($this->as)($this->manager, 'GET', "invoices/{$i->id}")->assertJsonPath('data.status', $status);
    expect(($this->as)($this->manager, 'GET', "invoices?status={$status}")->json('data.*.id'))->toBe([$i->id])
        ->and(($this->as)($this->manager, 'GET', 'invoices?status='.($status === 'open' ? 'overdue' : 'open'))->json('data'))->toBe([]);
})->with([['2026-03-25 15:59:59', 'open'], ['2026-03-25 16:00:00', 'overdue']]);

it('needs a reason to void', function (string $reason) {
    $i = ($this->invoice)();
    ($this->problem)(($this->as)($this->admin, 'POST', "invoices/{$i->id}/void", ['reason' => $reason]), 422, 'validation');
    expect(fn () => app(VoidInvoice::class)->handle($i->id, $reason, $this->admin))->toThrow(ValidationException::class);
})->with(['', '  ', str_repeat('x', 256)]);

it('allows each change to exactly the roles in the matrix', function (string $verb, array $allowed) {
    foreach (['admin', 'manager', 'rep', 'buyer', 'picker'] as $who) {
        if ($verb === 'invoice') {
            $code = ($this->bill)(($this->shipped)(), $this->{$who})->status();
        } else {
            $i = ($this->invoice)();
            if ($verb === 'unmark-paid') {
                ($this->do)($this->manager, $i, 'mark-paid')->assertOk();
            }
            $code = ($this->do)($this->{$who}, $i, $verb)->status();
        }
        expect($code)->toBe(in_array($who, $allowed, true) ? ($verb === 'invoice' ? 201 : 200) : ($who === 'picker' ? 404 : 403), "{$who} {$verb}");
    }
})->with([['invoice', ['admin', 'manager']], ['mark-paid', ['admin', 'manager']], ['unmark-paid', ['admin']], ['void', ['admin']]]);

it('shows invoices within scope, and hides the rest on every endpoint', function () {
    $mine = ($this->invoice)();
    $other = ($this->invoice)(($this->shipped)(1, Customer::factory()->create()))->load('order.customer'); // now: a buyer can't
    foreach ([$this->buyer, $this->rep] as $user) {
        ($this->as)($user, 'GET', "invoices/{$mine->id}")->assertOk();
        expect(($this->as)($user, 'GET', 'invoices')->assertOk()->json('data.*.id'))->toBe([$mine->id])
            ->and(($this->as)($user, 'GET', "invoices?customer_id={$other->order->customer_id}")->json('data'))->toBe([]);
        ($this->problem)(($this->as)($user, 'GET', "invoices/{$other->id}"), 404, 'not-found');
        foreach (['mark-paid', 'unmark-paid', 'void'] as $verb) {
            ($this->problem)(($this->do)($user, $other, $verb), 404, 'not-found');
        }
        ($this->problem)(($this->bill)(($this->shipped)(1, $other->order->customer), $user), 404, 'not-found');
    }
    expect(($this->as)($this->manager, 'GET', 'invoices')->json('data.*.id'))->toBe([$mine->id, $other->id])
        ->and(($this->as)($this->manager, 'GET', "invoices?customer_id={$other->order->customer_id}")->json('data.*.id'))->toBe([$other->id]);
    ($this->problem)(($this->as)($this->picker, 'GET', 'invoices'), 403, 'forbidden');
    ($this->problem)(($this->as)($this->picker, 'GET', "invoices/{$mine->id}"), 404, 'not-found');
});

it('lists by status, a page at a time', function () {
    $ids = fn (string $q) => ($this->as)($this->manager, 'GET', "invoices?{$q}")->assertOk()->json('data.*.id');
    [$open, $paid, $void] = [($this->invoice)(), ($this->invoice)(), ($this->invoice)()];
    ($this->do)($this->manager, $paid, 'mark-paid');
    ($this->do)($this->admin, $void, 'void');

    expect($ids('status=open'))->toBe([$open->id])->and($ids('status=paid'))->toBe([$paid->id])->and($ids('status=void'))->toBe([$void->id])->and($ids('status=overdue'))->toBe([]);
    $page = ($this->as)($this->manager, 'GET', 'invoices?limit=2');
    expect($ids('limit=2&cursor='.$page->json('meta.next_cursor')))->toBe([$void->id]);
    foreach (['status=lost', 'limit=0', 'customer_id=x', 'cursor=x'] as $bad) {
        ($this->problem)(($this->as)($this->manager, 'GET', "invoices?{$bad}"), 422, 'validation');
    }
});

it('needs a login', function () {
    foreach ([['POST', 'orders/1/invoice'], ['GET', 'invoices'], ['GET', 'invoices/1'], ['POST', 'invoices/1/mark-paid'], ['POST', 'invoices/1/unmark-paid'], ['POST', 'invoices/1/void']] as [$method, $uri]) {
        ($this->problem)($this->json($method, "/api/v1/{$uri}"), 401, 'unauthenticated');
    }
});

it('locks the customer before anything else whenever a debt moves or comes back', function () {
    $i = ($this->invoice)();
    ($this->do)($this->manager, $i, 'mark-paid')->assertOk();
    $first = [];
    $inside = false;
    DB::listen(function ($query) use (&$first, &$inside): void {
        $now = DB::transactionLevel() >= 2; // 1 is the test's own transaction
        if ($now && ! $inside) {
            $first[] = preg_match('/customers.*(for update|updlock)/is', $query->sql) === 1;
        }
        $inside = $now;
    });

    app(UnmarkInvoicePaid::class)->handle($i->id, $this->admin);
    app(VoidInvoice::class)->handle($i->id, 'x', $this->admin);
    app(InvoiceOrder::class)->handle($i->order_id, $this->admin);
    expect($first)->toBe([true, true, true]);
});

it('locks the invoice it decides on, because a race test can miss that', function () {
    $i = ($this->invoice)();
    $reads = [];
    DB::listen(function ($query) use (&$reads): void {
        if (DB::transactionLevel() >= 2 && preg_match('/^select .*from .?invoices.? /is', $query->sql)) {
            $reads[] = preg_match('/for update|updlock/i', $query->sql) === 1;
        }
    });

    app(MarkInvoicePaid::class)->handle($i->id, $this->manager);
    app(UnmarkInvoicePaid::class)->handle($i->id, $this->admin);
    app(VoidInvoice::class)->handle($i->id, 'x', $this->admin);
    expect($reads)->toBe([true, true, true]);
});
