<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Money;
use App\Models\Customer;
use App\Models\PriceList;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Database\Seeder;

/** 39 made-up customers, which with the demo customer makes 40. A quarter of them, the second buyer's included, order from the south warehouse. */
class DemoCustomerSeeder extends Seeder
{
    use DemoOnly;

    public const array NAMES = [
        'Alon Minimart',
        'Aling Cora Store',
        'Bagong Ani Grocery',
        'Balintawak Wholesale',
        'Batis Food Hub',
        'Bayanihan Co-op',
        'Bituin Supermart',
        'Burol Trading',
        'Dagat Provisions',
        'Daloy Enterprises',
        'Gulayan Express',
        'Hiraya Mart',
        'Ilaw Convenience',
        'Kabisera Foods',
        'Kalye Otso Store',
        'Kanto Central',
        'Laguna Pantry',
        'Lakbay Stores',
        'Liwasan Grocers',
        'Luntian Market',
        'Mabuhay Canteen Supply',
        'Malaya General Merchandise',
        'Mang Tonyo Store',
        'Marikit Minimart',
        'Maynilad Corner',
        'Munting Tindahan',
        'Naga Dry Goods',
        'Paraiso Resorts Supply',
        'Payapa Catering',
        'Pintuan Traders',
        'Puso Community Store',
        'Sampaguita Mart',
        'San Roque Grocery',
        'Silangan Wholesale',
        'Sinag Bakeshop Supply',
        'Taal View Provisions',
        'Tanglaw Stores',
        'Ulap Cafe Supply',
        'Yaman Trading',
    ];

    public function run(): void
    {
        $this->demoPassword();
        $lists = PriceList::query()->whereIn('name', ['Retail', 'Wholesale', 'Key accounts'])->pluck('id', 'name');
        $homes = Warehouse::query()->whereIn('code', ['MAIN', 'SOUTH'])->pluck('id', 'code');
        $reps = array_map(fn (string $login): int => User::query()->where('email', $login.'@suki.test')->sole()->id, ['sales_rep', 'sales_rep2', 'sales_rep3']);

        Customer::query()->where('code', 'DEMO')->whereNull('price_list_id')->update(['price_list_id' => $lists['Wholesale']]);

        foreach (self::NAMES as $i => $name) {
            $customer = Customer::query()->firstOrCreate(['code' => sprintf('C%03d', $i + 1)], [
                'name' => $name,
                'credit_limit' => Money::centavos([2_500_000, 5_000_000, 10_000_000, 25_000_000][$i % 4]),
                'payment_terms_days' => [7, 15, 30, 45][$i % 4],
            ]);

            if ($customer->sales_rep_id !== null) {
                continue; // set up by an earlier run; leave later edits alone
            }

            $customer->forceFill([
                'sales_rep_id' => $reps[$i % 3],
                'price_list_id' => [$lists['Retail'], $lists['Wholesale'], $lists['Key accounts'], null][$i % 4],
                'warehouse_id' => $homes[$i % 4 === 0 ? 'SOUTH' : 'MAIN'],
                'is_on_hold' => $held = in_array($i, [12, 27], true),
                'hold_reason' => $held ? 'Overdue balance' : null,
                'is_active' => $i !== 38,
            ])->save();
        }
    }
}
