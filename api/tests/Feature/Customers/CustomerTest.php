<?php

declare(strict_types=1);

use App\Actions\Customers\HoldCustomer;
use App\Actions\Customers\ReleaseHold;
use App\Actions\Customers\UpdateCustomer;
use App\Auth\Role;
use App\Domain\Money;
use App\Domain\Orders\OrderStatus;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\PriceList;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->admin = User::factory()->create(['role' => Role::Admin]);
    $this->manager = User::factory()->create(['role' => Role::SalesManager]);
    $this->rep = User::factory()->create(['role' => Role::SalesRep]);
    $this->picker = User::factory()->create(['role' => Role::Warehouse, 'warehouse_id' => Warehouse::factory()]);
    $this->customer = Customer::factory()->create(['name' => 'Alpha', 'sales_rep_id' => $this->rep->id, 'credit_limit' => Money::centavos(1_000)]);
    $this->other = Customer::factory()->create(['name' => 'Beta', 'credit_limit' => Money::centavos(100)]);
    $this->buyer = User::factory()->create(['role' => Role::Customer, 'customer_id' => $this->customer->id]);
    $this->owe = fn (Customer $c, int $total, OrderStatus $s = OrderStatus::Approved): Order => tap(Order::factory()->create(['customer_id' => $c->id, 'status' => $s]), fn (Order $o) => $o->forceFill(['total' => Money::centavos($total)])->save());
    $this->as = function (User $user, string $method, string $uri, array $body = []): TestResponse {
        app('auth')->forgetGuards();

        return $this->actingAs($user, 'sanctum')->json($method, "/api/v1/{$uri}", $body);
    };
});

it('shows credit on one customer and on the list, each its own', function () {
    ($this->owe)($this->customer, 300);
    Invoice::factory()->create(['order_id' => ($this->owe)($this->customer, 1, OrderStatus::Invoiced)->id, 'amount' => Money::centavos(200)]);
    ($this->owe)($this->other, 150);
    $credit = fn (array $c): array => [$c['credit_limit']['amount'], $c['exposure']['amount'], $c['available_credit']['amount']];

    expect($credit(($this->as)($this->manager, 'GET', "customers/{$this->customer->id}")->assertOk()->json('data')))->toBe([1_000, 500, 500])
        ->and(array_map($credit, ($this->as)($this->manager, 'GET', 'customers')->assertOk()->json('data')))->toBe([[1_000, 500, 500], [100, 150, -50]]);
});

it('asks the same number of questions however many customers it lists', function () {
    $count = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        ($this->as)($this->manager, 'GET', 'customers')->assertOk();

        return count(DB::getQueryLog());
    };
    $two = $count();
    Customer::factory()->count(5)->create();
    expect($count())->toBe($two);
});

it('scopes customers by role', function () {
    $ids = fn (User $u) => ($this->as)($u, 'GET', 'customers')->json('data.*.id');
    expect($ids($this->admin))->toBe([$this->customer->id, $this->other->id])->and($ids($this->rep))->toBe([$this->customer->id]);
    ($this->as)($this->rep, 'GET', "customers/{$this->other->id}")->assertNotFound();
    foreach ([$this->buyer, $this->picker] as $user) {
        ($this->as)($user, 'GET', 'customers')->assertForbidden();
    }
    ($this->as)($this->buyer, 'GET', "customers/{$this->customer->id}")->assertForbidden(); // theirs, but the record is for staff
    ($this->as)($this->picker, 'GET', "customers/{$this->customer->id}")->assertNotFound();
});

it('filters customers', function () {
    $this->other->forceFill(['is_on_hold' => true, 'hold_reason' => 'x'])->save();
    $ids = fn (string $q) => ($this->as)($this->manager, 'GET', "customers?{$q}")->assertOk()->json('data.*.id');
    expect($ids('search=alp'))->toBe([$this->customer->id])->and($ids('search='.strtolower($this->other->code)))->toBe([$this->other->id])
        ->and($ids('on_hold=1'))->toBe([$this->other->id])->and($ids('on_hold=0'))->toBe([$this->customer->id]);
});

it('shows a buyer their own credit and nothing else', function () {
    ($this->owe)($this->customer, 300);
    ($this->owe)($this->other, 999);
    $r = ($this->as)($this->buyer, 'GET', 'me/credit')->assertOk();
    expect(array_keys($r->json('data')))->toBe(['is_on_hold', 'credit_limit', 'exposure', 'available_credit'])
        ->and([$r->json('data.credit_limit.amount'), $r->json('data.exposure.amount'), $r->json('data.available_credit.amount')])->toBe([1_000, 300, 700]);
    foreach ([$this->admin, $this->manager, $this->rep, $this->picker] as $user) {
        ($this->as)($user, 'GET', 'me/credit')->assertForbidden();
    }
});

it('puts a customer on hold and releases it, with reasons, audited', function () {
    $do = fn (string $verb, array $body = ['reason' => 'Late']) => ($this->as)($this->manager, 'POST', "customers/{$this->customer->id}/{$verb}", $body);
    $do('release-hold')->assertStatus(409);
    $do('hold', [])->assertStatus(422);
    $do('hold', ['reason' => '  '])->assertStatus(422);
    $do('hold')->assertOk()->assertJsonPath('data.is_on_hold', true)->assertJsonPath('data.hold_reason', 'Late');
    $do('hold')->assertStatus(409);
    $do('release-hold', ['reason' => ''])->assertStatus(422);
    $do('release-hold')->assertOk()->assertJsonPath('data.is_on_hold', false)->assertJsonPath('data.hold_reason', null);
    expect(DB::table('audit_logs')->where('subject_type', 'customer')->orderBy('id')->pluck('action')->all())->toBe(['customer.held', 'customer.released'])
        ->and($this->other->fresh()->is_on_hold)->toBeFalse();
});

it('allows holds to exactly the roles in the matrix', function () {
    foreach (['admin' => 200, 'manager' => 200, 'rep' => 403, 'buyer' => 403, 'picker' => 404] as $who => $status) {
        $this->customer->forceFill(['is_on_hold' => false, 'hold_reason' => null])->save();
        ($this->as)($this->{$who}, 'POST', "customers/{$this->customer->id}/hold", ['reason' => 'x'])->assertStatus($status);
        $this->customer->forceFill(['is_on_hold' => true, 'hold_reason' => 'x'])->save();
        ($this->as)($this->{$who}, 'POST', "customers/{$this->customer->id}/release-hold", ['reason' => 'x'])->assertStatus($status);
    }
    ($this->as)($this->rep, 'POST', "customers/{$this->other->id}/hold", ['reason' => 'x'])->assertNotFound();
});

it('locks the customer first when the hold changes, so a submit sees one or the other', function () {
    $first = [];
    $inside = false;
    DB::listen(function ($query) use (&$first, &$inside): void {
        $now = DB::transactionLevel() >= 2;
        if ($now && ! $inside) {
            $first[] = preg_match('/customers.*(for update|updlock)/is', $query->sql) === 1;
        }
        $inside = $now;
    });
    app(HoldCustomer::class)->handle($this->customer->id, 'x', $this->manager);
    app(ReleaseHold::class)->handle($this->customer->id, 'x', $this->manager);
    expect($first)->toBe([true, true]);
});

it('checks the reason whoever calls the action, not just over HTTP', function (string $action) {
    $this->customer->forceFill(['is_on_hold' => str_contains($action, 'Release'), 'hold_reason' => null])->save();
    foreach (['', '  ', str_repeat('x', 256)] as $reason) {
        expect(fn () => app($action)->handle($this->customer->id, $reason, $this->manager))->toThrow(ValidationException::class);
    }
})->with([HoldCustomer::class, ReleaseHold::class]);

// --- adding and changing customers (admin)

it('adds a customer for admins only, with a rep, price list and home warehouse', function () {
    $list = PriceList::factory()->create();
    $wh = Warehouse::factory()->create();
    $body = ['code' => 'NEW-1', 'name' => ' Bagong Tindahan ', 'credit_limit' => 500_000, 'payment_terms_days' => 15, 'sales_rep_id' => $this->rep->id, 'price_list_id' => $list->id, 'warehouse_id' => $wh->id];

    foreach ([$this->manager, $this->rep, $this->buyer] as $outsider) {
        ($this->as)($outsider, 'POST', 'customers', [])->assertForbidden(); // before the body is looked at
    }
    $r = ($this->as)($this->admin, 'POST', 'customers', $body)->assertCreated();
    expect($r->json('data'))->toMatchArray(['code' => 'NEW-1', 'name' => 'Bagong Tindahan', 'payment_terms_days' => 15, 'sales_rep_id' => $this->rep->id, 'price_list_id' => $list->id, 'warehouse_id' => $wh->id, 'is_active' => true, 'is_on_hold' => false])
        ->and($r->json('data.credit_limit.amount'))->toBe(500_000)
        ->and($r->json('data.available_credit.amount'))->toBe(500_000)
        ->and(DB::table('audit_logs')->where('action', 'customer.created')->count())->toBe(1);

    // The new customer is the rep's to see.
    expect(($this->as)($this->rep, 'GET', 'customers')->json('data.*.code'))->toContain('NEW-1');
});

it('refuses a customer with a taken code, an inactive or non-rep, or a negative limit', function (array $more, string $field, ?string $message) {
    $body = [...['code' => 'X-1', 'name' => 'X', 'credit_limit' => 0, 'payment_terms_days' => 0], ...$more];
    if (($more['sales_rep_id'] ?? null) === 'manager') {
        $body['sales_rep_id'] = $this->manager->id;
    }
    if (($more['code'] ?? null) === 'TAKEN') {
        Customer::factory()->create(['code' => 'TAKEN']);
    }
    $r = ($this->as)($this->admin, 'POST', 'customers', $body)->assertUnprocessable();
    expect($r->json("errors.{$field}"))->not->toBeNull();
    if ($message !== null) {
        expect($r->json("errors.{$field}.0"))->toBe($message);
    }
})->with([
    'a taken code' => [['code' => 'TAKEN'], 'code', 'Another customer has this code.'],
    'a manager as rep' => [['sales_rep_id' => 'manager'], 'sales_rep_id', 'Choose an active sales rep.'],
    'a negative limit' => [['credit_limit' => -1], 'credit_limit', null],
    'terms over a year' => [['payment_terms_days' => 366], 'payment_terms_days', null],
    'a code with spaces' => [['code' => 'A B'], 'code', 'Letters, digits and dashes only.'],
]);

it('changes a customer, and a lower limit applies to what they owe now', function () {
    ($this->owe)($this->customer, 800);
    $other = User::factory()->create(['role' => Role::SalesRep]);
    $put = fn (array $more = [], ?User $as = null) => ($this->as)($as ?? $this->admin, 'PUT', "customers/{$this->customer->id}", [
        ...['code' => $this->customer->code, 'name' => 'Alpha Store', 'credit_limit' => 500, 'payment_terms_days' => 45, 'sales_rep_id' => $other->id, 'price_list_id' => null, 'warehouse_id' => null, 'is_active' => true], ...$more,
    ]);

    $r = $put()->assertOk();
    expect($r->json('data'))->toMatchArray(['name' => 'Alpha Store', 'payment_terms_days' => 45, 'sales_rep_id' => $other->id])
        ->and($r->json('data.available_credit.amount'))->toBe(-300); // over the new limit, shown, not refused

    $put([], $this->manager)->assertForbidden();
    ($this->as)($this->rep, 'PUT', "customers/{$this->customer->id}", ['code' => 'x', 'name' => 'x', 'credit_limit' => 1, 'payment_terms_days' => 1, 'is_active' => true])->assertNotFound(); // no longer theirs
    expect(DB::table('audit_logs')->where('action', 'customer.updated')->count())->toBe(1);
});

it('signs out the buyers of a customer that is deactivated, and lets them back on reactivation', function () {
    $this->buyer->createToken('phone');
    $put = fn (bool $active) => ($this->as)($this->admin, 'PUT', "customers/{$this->customer->id}", ['code' => $this->customer->code, 'name' => 'Alpha', 'credit_limit' => 1_000, 'payment_terms_days' => 30, 'sales_rep_id' => $this->rep->id, 'is_active' => $active]);

    $put(false)->assertOk()->assertJsonPath('data.is_active', false);
    expect($this->buyer->tokens()->count())->toBe(0)->and($this->buyer->refresh()->canAuthenticate())->toBeFalse();
    $put(true)->assertOk();
    expect($this->buyer->refresh()->canAuthenticate())->toBeTrue();
});

it('locks the customer first when it changes, so a submit sees one limit or the other', function () {
    $first = [];
    $inside = false;
    DB::listen(function ($query) use (&$first, &$inside): void {
        $now = DB::transactionLevel() >= 2;
        if ($now && ! $inside) {
            $first[] = preg_match('/customers.*(for update|updlock)/is', $query->sql) === 1;
        }
        $inside = $now;
    });
    app(UpdateCustomer::class)->handle($this->customer->id, ['code' => $this->customer->code, 'name' => 'A', 'credit_limit' => 1, 'payment_terms_days' => 1, 'sales_rep_id' => null, 'price_list_id' => null, 'warehouse_id' => null, 'is_active' => true], $this->admin);
    expect($first)->toBe([true]);
});
