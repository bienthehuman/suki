<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Auth\Role;
use App\Domain\Money;
use App\Models\Customer;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Database\Seeder;
use RuntimeException;

/** One demo login per role: <role>@suki.test. Refuses to run outside local and demo. */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $password = config('app.demo_password');

        if (! app()->environment('local', 'demo') || ! is_string($password) || $password === '') {
            throw new RuntimeException('Demo users are only seeded when APP_ENV is local or demo and DEMO_PASSWORD is set.');
        }

        $customer = Customer::query()->firstOrCreate(
            ['code' => 'DEMO'],
            ['name' => 'Demo Customer', 'credit_limit' => Money::centavos(10_000_000), 'payment_terms_days' => 30],
        );

        $warehouse = Warehouse::query()->firstOrCreate(['code' => 'MAIN'], ['name' => 'Main warehouse']);

        foreach (Role::cases() as $role) {
            User::query()->firstOrNew(['email' => $role->value.'@suki.test'])->forceFill([
                'name' => 'Demo '.str_replace('_', ' ', $role->value),
                'password' => $password,
                'role' => $role,
                'customer_id' => $role === Role::Customer ? $customer->id : null,
                'warehouse_id' => $role === Role::Warehouse ? $warehouse->id : null,
            ])->save();
        }

        $customer->update(['sales_rep_id' => User::query()->where('role', Role::SalesRep)->value('id')]);
    }
}
