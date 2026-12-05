<?php

declare(strict_types=1);

use App\Actions\Reports\ArAging;
use App\Actions\Reports\SalesByCustomer;
use App\Auth\Role;
use App\Domain\Money;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\User;
use Carbon\CarbonImmutable;

/*
 * The report SQL differs per dialect (app/Reports/sql). These rows sit on every edge the
 * dialects could disagree on: Manila month boundaries, days late around each bucket, paid
 * and void invoices, names that sort differently by case. The expected results are written
 * out, so all four databases must give exactly these (CI runs this on each).
 */

beforeEach(function () {
    $this->admin = User::factory()->create(['role' => Role::Admin]);
    $this->customer = fn (string $name): Customer => Customer::factory()->create(['name' => $name]);
    $this->invoice = function (Customer $customer, int $amount, string $issuedUtc, string $due = '2026-12-31', array $more = []): void {
        Invoice::factory()->create([
            'order_id' => Order::factory()->create(['customer_id' => $customer->id])->id,
            'amount' => Money::centavos($amount),
            'issued_at' => $issuedUtc,
            'due_date' => $due,
            ...$more,
        ]);
    };
    $this->paid = ['paid_at' => '2026-02-01 00:00:00', 'paid_recorded_by' => fn () => User::factory()->create()->id];
    $this->void = ['voided_at' => '2026-02-01 00:00:00', 'void_reason' => 'Wrong customer'];
});

it('buckets sales by Manila month, leaving out void invoices, on every database', function () {
    $alpha = ($this->customer)('alpha Store');
    $bravo = ($this->customer)('Bravo Mart');
    $charlie = ($this->customer)('Charlie Shop');
    ($this->invoice)($alpha, 7, '2025-12-31 15:59:59');   // Manila 31 Dec 23:59:59: before the range
    ($this->invoice)($alpha, 50, '2025-12-31 16:00:00');  // Manila 1 Jan 00:00: January
    ($this->invoice)($alpha, 100, '2026-01-31 15:59:59'); // Manila 31 Jan 23:59:59: January
    ($this->invoice)($alpha, 200, '2026-01-31 16:00:00'); // Manila 1 Feb: February
    ($this->invoice)($alpha, 999, '2026-02-10 03:00:00', more: $this->void);
    ($this->invoice)($bravo, 300, '2026-03-01 00:00:00', more: $this->paid); // paid still counts as sold
    ($this->invoice)($bravo, 1000, '2026-03-31 15:59:59'); // Manila 31 Mar: March
    ($this->invoice)($bravo, 5, '2026-03-31 16:00:00');    // Manila 1 Apr: after the range
    ($this->invoice)($charlie, 400, '2026-02-15 00:00:00', more: $this->void);

    $report = app(SalesByCustomer::class)->handle('2026-01', '2026-03', $this->admin);

    expect($report)->toBe([
        'months' => ['2026-01', '2026-02', '2026-03'],
        'rows' => [
            ['customer_id' => $bravo->id, 'customer_name' => 'Bravo Mart', 'months' => ['2026-01' => 0, '2026-02' => 0, '2026-03' => 1300], 'total' => 1300],
            ['customer_id' => $alpha->id, 'customer_name' => 'alpha Store', 'months' => ['2026-01' => 150, '2026-02' => 200, '2026-03' => 0], 'total' => 350],
        ],
        'totals' => ['2026-01' => 150, '2026-02' => 200, '2026-03' => 1300],
        'total' => 1650,
    ]);
});

it('ages open invoices by days past due on the Manila date, on every database', function () {
    $alpha = ($this->customer)('alpha Store');
    $bravo = ($this->customer)('Bravo Mart');
    $tie = ($this->customer)('Able Corner'); // owes what alpha owes: then by name, ignoring case
    foreach ([
        ['2026-06-20', 20], // not due for 5 days
        ['2026-06-15', 10], // due today: current
        ['2026-06-14', 30], // 1 day late
        ['2026-05-16', 40], // 30
        ['2026-05-15', 50], // 31
        ['2026-04-16', 60], // 60
        ['2026-04-15', 70], // 61
        ['2026-03-17', 80], // 90
        ['2026-03-16', 90], // 91
    ] as [$due, $amount]) {
        ($this->invoice)($alpha, $amount, '2026-01-01 00:00:00', $due);
    }
    ($this->invoice)($alpha, 1000, '2026-01-01 00:00:00', '2026-01-01', $this->paid);
    ($this->invoice)($alpha, 2000, '2026-01-01 00:00:00', '2026-01-01', $this->void);
    ($this->invoice)($bravo, 5000, '2026-01-01 00:00:00', '2026-01-01');
    ($this->invoice)($tie, 450, '2026-01-01 00:00:00', '2026-06-15');

    // 00:30 in Manila is still the day before in UTC: the report must use the Manila date.
    $this->travelTo(CarbonImmutable::parse('2026-06-15 00:30', 'Asia/Manila'));
    $report = app(ArAging::class)->handle($this->admin);

    $row = fn (Customer $c, int $invoices, array $buckets): array => ['customer_id' => $c->id, 'customer_name' => $c->name, 'invoices' => $invoices, ...$buckets, 'total' => array_sum($buckets)];
    expect($report)->toBe([
        'as_of' => '2026-06-15',
        'rows' => [
            $row($bravo, 1, ['current' => 0, 'days_1_30' => 0, 'days_31_60' => 0, 'days_61_90' => 0, 'over_90' => 5000]),
            $row($tie, 1, ['current' => 450, 'days_1_30' => 0, 'days_31_60' => 0, 'days_61_90' => 0, 'over_90' => 0]),
            $row($alpha, 9, ['current' => 30, 'days_1_30' => 70, 'days_31_60' => 110, 'days_61_90' => 150, 'over_90' => 90]),
        ],
        'totals' => ['invoices' => 11, 'current' => 480, 'days_1_30' => 70, 'days_31_60' => 110, 'days_61_90' => 150, 'over_90' => 5090, 'total' => 5900],
    ]);
});
