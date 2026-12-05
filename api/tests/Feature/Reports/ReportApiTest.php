<?php

declare(strict_types=1);

use App\Auth\Role;
use App\Domain\Money;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\User;
use App\Models\Warehouse;
use Carbon\CarbonImmutable;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    $this->manager = User::factory()->create(['role' => Role::SalesManager]);
    $this->as = function (User $user, string $uri): TestResponse {
        app('auth')->forgetGuards();

        return $this->actingAs($user, 'sanctum')->getJson("/api/v1/reports/{$uri}");
    };
    $this->travelTo(CarbonImmutable::parse('2026-12-05 09:00', 'Asia/Manila'));
    $customer = Customer::factory()->create(['name' => 'Sari-sari Uno']);
    Invoice::factory()->create(['order_id' => Order::factory()->create(['customer_id' => $customer->id])->id, 'amount' => Money::centavos(123_450), 'issued_at' => '2026-11-10 02:00:00', 'due_date' => '2026-11-20']);
});

it('gives sales by customer and month, the last 12 months by default, with money as amount and text', function () {
    $response = ($this->as)($this->manager, 'sales-by-customer')->assertOk();

    expect($response->json('meta.from'))->toBe('2026-01')->and($response->json('meta.to'))->toBe('2026-12')
        ->and($response->json('meta.months'))->toHaveCount(12)
        ->and($response->json('meta.total'))->toBe(['amount' => 123_450, 'formatted' => '₱1,234.50'])
        ->and($response->json('data.0'))->toMatchArray(['customer_name' => 'Sari-sari Uno', 'total' => ['amount' => 123_450, 'formatted' => '₱1,234.50']])
        ->and($response->json('data.0.months.10'))->toBe(['month' => '2026-11', 'amount' => ['amount' => 123_450, 'formatted' => '₱1,234.50']]);

    expect(($this->as)($this->manager, 'sales-by-customer?from=2026-11&to=2026-11')->json('meta.months'))->toBe(['2026-11']);
});

it('refuses months it cannot read, in the wrong order, or more than 24', function (string $query, string $field) {
    ($this->as)($this->manager, "sales-by-customer?{$query}")->assertUnprocessable()->assertJsonValidationErrors($field);
})->with([
    'not a month' => ['from=2026-13', 'from'],
    'a date' => ['to=2026-12-01', 'to'],
    'backwards' => ['from=2026-06&to=2026-05', 'to'],
    '25 months' => ['from=2024-12&to=2026-12', 'to'],
]);

it('gives AR aging for today in Manila', function () {
    $response = ($this->as)($this->manager, 'ar-aging')->assertOk();

    expect($response->json('meta.as_of'))->toBe('2026-12-05')
        ->and($response->json('data.0'))->toMatchArray(['customer_name' => 'Sari-sari Uno', 'invoices' => 1, 'days_1_30' => ['amount' => 123_450, 'formatted' => '₱1,234.50'], 'current' => ['amount' => 0, 'formatted' => '₱0.00']])
        ->and($response->json('meta.totals.total.amount'))->toBe(123_450)
        ->and($response->json('meta.totals.invoices'))->toBe(1);
});

it('is for admins and sales managers only, refused before the months are read', function () {
    ($this->as)(User::factory()->create(['role' => Role::Admin]), 'ar-aging')->assertOk();
    foreach ([Role::SalesRep, Role::Warehouse, Role::Customer] as $role) {
        $user = User::factory()->create(['role' => $role, ...match ($role) {
            Role::Warehouse => ['warehouse_id' => Warehouse::factory()->create()->id],
            Role::Customer => ['customer_id' => Customer::factory()->create()->id],
            default => [],
        }]);
        ($this->as)($user, 'sales-by-customer?from=nonsense')->assertForbidden();
        ($this->as)($user, 'ar-aging')->assertForbidden();
    }
});
