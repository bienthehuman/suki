<?php

declare(strict_types=1);

use App\Actions\Credit\CheckCredit;
use App\Actions\Credit\CreditExposure;
use App\Actions\Credit\CustomerTransaction;
use App\Domain\Money;
use App\Domain\Orders\OrderStatus;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;

beforeEach(function () {
    $this->customer = Customer::factory()->create(['credit_limit' => Money::centavos(100_000)]);
    $this->order = fn (OrderStatus $status, int $total, ?Customer $c = null): Order => tap(Order::factory()->create(['customer_id' => ($c ?? $this->customer)->id, 'status' => $status]), fn (Order $o) => $o->forceFill(['total' => Money::centavos($total)])->save());
    $this->exposure = fn (): int => app(CreditExposure::class)->handle($this->customer->id)->centavos;
    $this->check = fn (int $total) => app(CustomerTransaction::class)->run($this->customer->id, fn ($locked) => app(CheckCredit::class)->handle($locked, Money::centavos($total)));
});

it('is zero for a customer with nothing open', function () {
    expect(($this->exposure)())->toBe(0);
});

it('counts an order in exactly the statuses the docs say', function () {
    foreach (OrderStatus::cases() as $i => $status) {
        ($this->order)($status, 10 ** $i);
    }

    // 1 draft, 10 pending, 100 approved, 1,000 picking, 10,000 packed, 100,000 shipped, then invoiced, cancelled, rejected
    expect(($this->exposure)())->toBe(111_110);
});

it("leaves out other customers' orders and invoices", function () {
    $other = Customer::factory()->create();
    ($this->order)(OrderStatus::Approved, 500, $other);
    Invoice::factory()->create(['order_id' => ($this->order)(OrderStatus::Invoiced, 700, $other)->id]);

    expect(($this->exposure)())->toBe(0);
});

it('counts an invoiced order once, by its unpaid invoice', function () {
    $order = ($this->order)(OrderStatus::Invoiced, 700);
    $invoice = Invoice::factory()->create(['order_id' => $order->id, 'amount' => Money::centavos(700)]);
    expect(($this->exposure)())->toBe(700);

    $invoice->forceFill(['paid_at' => now(), 'paid_recorded_by' => User::factory()->create()->id])->save();
    expect(($this->exposure)())->toBe(0);

    $invoice->forceFill(['paid_at' => null, 'paid_recorded_by' => null, 'voided_at' => now(), 'void_reason' => 'x'])->save();
    $order->update(['status' => OrderStatus::Shipped]);
    expect(($this->exposure)())->toBe(700);
});

it('adds orders and invoices, beyond 32 bits', function () {
    $order = ($this->order)(OrderStatus::Invoiced, 1);
    Invoice::factory()->create(['order_id' => $order->id, 'amount' => Money::centavos(5_000_000_000)]);
    ($this->order)(OrderStatus::Approved, 6_000_000_000);
    ($this->order)(OrderStatus::PendingApproval, 7_000_000_000);

    expect(($this->exposure)())->toBe(18_000_000_000);
});

it('approves within the limit, and sends the rest to a manager', function () {
    ($this->order)(OrderStatus::Approved, 60_000);

    expect(($this->check)(40_000)->status)->toBe(OrderStatus::Approved)
        ->and(($this->check)(40_001)->status)->toBe(OrderStatus::PendingApproval)
        ->and(($this->check)(40_001)->exposure->centavos)->toBe(60_000)->and(($this->check)(1)->limit->centavos)->toBe(100_000);
});

it('sends every order of a customer on hold to a manager', function () {
    $this->customer->forceFill(['is_on_hold' => true, 'hold_reason' => 'x'])->save();

    expect(($this->check)(1)->status)->toBe(OrderStatus::PendingApproval);
});

it('uses the limit as it is under the lock, not as the caller last saw it', function () {
    $this->customer->credit_limit; // read before
    Customer::query()->whereKey($this->customer->id)->update(['credit_limit' => 5]);

    expect(($this->check)(6)->status)->toBe(OrderStatus::PendingApproval);
});

it('rejects an unknown customer', function () {
    app(CustomerTransaction::class)->run(999_999, fn () => true);
})->throws(ModelNotFoundException::class);
