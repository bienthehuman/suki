<?php

declare(strict_types=1);

use App\Actions\Credit\CreditExposure;
use App\Actions\Invoices\InvoiceOrder;
use App\Actions\Invoices\MarkInvoicePaid;
use App\Auth\Role;
use App\Domain\Money;
use App\Domain\Orders\OrderStatus;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Support\Facades\DB;
use Tests\Concurrency\Parallel;

beforeEach(function () {
    $this->admin = User::factory()->create(['role' => Role::Admin]);
    $this->wh = Warehouse::factory()->create();
    $this->customer = fn (): Customer => Customer::factory()->create();
    $this->shipped = fn (?Customer $c = null): Order => tap(Order::factory()->create(['customer_id' => ($c ?? ($this->customer)())->id, 'warehouse_id' => $this->wh->id]), fn (Order $o) => $o->forceFill(['status' => OrderStatus::Shipped, 'total' => Money::centavos(700)])->save());
    $this->invoice = fn (?Order $o = null): Invoice => app(InvoiceOrder::class)->handle(($o ?? ($this->shipped)())->id, $this->admin);
    $this->job = fn (string $action, int $id, mixed ...$more): array => ['act', ["Invoices\\{$action}", $id, $this->admin->id, ...$more]];
    $this->race = fn (array $jobs): array => array_count_values(Parallel::run($jobs));
});

it('invoices an order once when 10 people try', function () {
    $o = ($this->shipped)();

    expect(($this->race)(array_fill(0, 10, ($this->job)('InvoiceOrder', $o->id))))->toEqual(['ok' => 1, 'AlreadyInvoiced' => 9])->and(Invoice::query()->count())->toBe(1);
});

it('numbers 20 simultaneous invoices of different customers with no gap', function () {
    $jobs = array_map(fn (): array => ($this->job)('InvoiceOrder', ($this->shipped)()->id), range(1, 20));
    $year = now('Asia/Manila')->format('Y');

    expect(($this->race)($jobs))->toBe(['ok' => 20])
        ->and(DB::table('invoices')->orderBy('number')->pluck('number')->all())->toBe(array_map(fn (int $i): string => sprintf('INV-%s-%06d', $year, $i), range(1, 20)));
});

it('either pays or voids an invoice, never both', function () {
    foreach (range(1, 4) as $round) {
        $i = ($this->invoice)();
        $jobs = [];
        foreach (range(1, 4) as $_) {
            array_push($jobs, ($this->job)('MarkInvoicePaid', $i->id), ($this->job)('VoidInvoice', $i->id, 'race'));
        }
        expect(($this->race)($jobs))->toEqual(['ok' => 1, 'InvalidTransition' => 7]);
        $i->refresh();
        expect(($i->paid_at === null) !== ($i->voided_at === null))->toBeTrue()->and($i->order->status)->toBe($i->paid_at === null ? OrderStatus::Shipped : OrderStatus::Invoiced);
    }
});

it('takes back a payment once when 10 people try', function () {
    $i = ($this->invoice)();
    app(MarkInvoicePaid::class)->handle($i->id, $this->admin);

    expect(($this->race)(array_fill(0, 10, ($this->job)('UnmarkInvoicePaid', $i->id))))->toEqual(['ok' => 1, 'InvalidTransition' => 9]);
});

it('never hides a debt from a credit check while it moves between order and invoice', function () {
    // Each order owes 700 all along, as an order or as an invoice. Readers under the lock must always see all of it.
    $c = ($this->customer)();
    $jobs = [];
    foreach (range(1, 6) as $_) {
        $jobs[] = ['invoiceAndVoid', [($this->shipped)($c)->id, $this->admin->id, 6]];
    }
    foreach (range(1, 4) as $_) {
        $jobs[] = ['watchExposure', [$c->id, 4_200, 15]];
    }

    expect(($this->race)($jobs))->toBe(['ok' => 10])->and(app(CreditExposure::class)->handle($c->id)->centavos)->toBe(4_200);
});

it('finishes invoices, voids and payments of different customers side by side', function () {
    $jobs = [];
    foreach (range(1, 8) as $_) {
        array_push($jobs, ($this->job)('InvoiceOrder', ($this->shipped)()->id), ($this->job)('VoidInvoice', ($this->invoice)()->id, 'race'), ($this->job)('MarkInvoicePaid', ($this->invoice)()->id));
    }

    expect(($this->race)($jobs))->toBe(['ok' => 24]);
});
