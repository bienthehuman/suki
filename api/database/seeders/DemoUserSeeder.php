<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Actions\Catalog\CreateWarehouse;
use App\Auth\Role;
use App\Domain\Money;
use App\Models\Customer;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Database\Seeder;

/** One demo login per role (<role>@suki.test), two more reps, a second customer's buyer and the second warehouse with its own picker. */
class DemoUserSeeder extends Seeder
{
    use DemoOnly;

    public function run(): void
    {
        $password = $this->demoPassword();
        $warehouse = Warehouse::query()->firstOrCreate(['code' => 'MAIN'], ['name' => 'Main warehouse']);
        $customer = Customer::query()->firstOrCreate(
            ['code' => 'DEMO'],
            ['name' => 'Demo Customer', 'credit_limit' => Money::centavos(10_000_000), 'payment_terms_days' => 30],
        );
        $second = Customer::query()->firstOrCreate(
            ['code' => 'C001'],
            ['name' => 'Alon Minimart', 'credit_limit' => Money::centavos(5_000_000), 'payment_terms_days' => 15],
        );

        foreach (Role::cases() as $role) {
            $this->user($role->value, 'Demo '.str_replace('_', ' ', $role->value), $role, $password, $customer, $warehouse);
        }
        $this->user('sales_rep2', 'Demo sales rep 2', Role::SalesRep, $password, $customer, $warehouse);
        $this->user('sales_rep3', 'Demo sales rep 3', Role::SalesRep, $password, $customer, $warehouse);
        $this->user('customer2', 'Demo customer 2', Role::Customer, $password, $second, $warehouse);

        // Through the action, so a database seeded before it existed gets its stock rows too.
        $south = Warehouse::query()->where('code', 'SOUTH')->first()
            ?? app(CreateWarehouse::class)->handle(['code' => 'SOUTH', 'name' => 'South warehouse'], User::query()->where('email', 'admin@suki.test')->sole());
        $this->user('warehouse2', 'Demo warehouse 2', Role::Warehouse, $password, $customer, $south);
        Customer::query()->where('code', 'DEMO')->whereNull('warehouse_id')->update(['warehouse_id' => $warehouse->id]);

        if ($customer->sales_rep_id === null) {
            $customer->update(['sales_rep_id' => User::query()->where('email', 'sales_rep@suki.test')->sole()->id]);
        }
    }

    private function user(string $login, string $name, Role $role, string $password, Customer $customer, Warehouse $warehouse): void
    {
        User::query()->firstOrNew(['email' => $login.'@suki.test'])->forceFill([
            'name' => $name,
            'password' => $password,
            'role' => $role,
            'customer_id' => $role === Role::Customer ? $customer->id : null,
            'warehouse_id' => $role === Role::Warehouse ? $warehouse->id : null,
        ])->save();
    }
}
