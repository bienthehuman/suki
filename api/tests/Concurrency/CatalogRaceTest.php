<?php

declare(strict_types=1);

use App\Auth\Role;
use App\Models\Customer;
use App\Models\PriceList;
use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Concurrency\Parallel;

it('gives a SKU to one of 10 products created at once, and tells the rest it is taken', function () {
    $admin = User::factory()->create(['role' => Role::Admin]);
    $outcomes = Parallel::run(array_fill(0, 10, ['product', [1, $admin->id]]));
    $kinds = array_count_values(array_map(fn (string $o): string => explode(':', $o)[0], $outcomes));

    expect($kinds)->toEqual(['ok' => 1, 'ValidationException' => 9])->and(Product::query()->count())->toBe(1);
});

it('adds a tier once when 10 people try', function () {
    $admin = User::factory()->create(['role' => Role::Admin]);
    [$list, $p] = [PriceList::factory()->create(), Product::factory()->create()];
    $outcomes = Parallel::run(array_fill(0, 10, ['tier', [$list->id, $p->id, $admin->id]]));
    $kinds = array_count_values(array_map(fn (string $o): string => explode(':', $o)[0], $outcomes));

    expect($kinds)->toEqual(['ok' => 1, 'ValidationException' => 9]);
});

it('puts a customer on hold once when 10 people try', function () {
    $manager = User::factory()->create(['role' => Role::SalesManager]);
    $c = Customer::factory()->create();

    expect(array_count_values(Parallel::run(array_fill(0, 10, ['act', ['Customers\\HoldCustomer', $c->id, $manager->id, 'race']]))))->toEqual(['ok' => 1, 'InvalidTransition' => 9])
        ->and(DB::table('audit_logs')->where('action', 'customer.held')->count())->toBe(1);
});
