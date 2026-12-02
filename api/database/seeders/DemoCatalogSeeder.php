<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Actions\Catalog\CreateProduct;
use App\Actions\Stock\ReceiveStock;
use App\Domain\Money;
use App\Models\PriceList;
use App\Models\PriceListItem;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * 320 grocery products (made-up brands), their opening stock in both warehouses and three price lists.
 * Products and stock go through the actions, so the ledger explains every unit.
 */
class DemoCatalogSeeder extends Seeder
{
    use DemoOnly;

    /** category code => [product, unit, smallest size's price in centavos, four sizes] */
    private const array RANGE = [
        'RICE' => ['rice', 'sack', 28_000, ['5 kg', '10 kg', '25 kg', '50 kg']],
        'NOOD' => ['instant noodles', 'case', 24_000, ['24 x 55 g', '48 x 55 g', '72 x 55 g', '96 x 55 g']],
        'SARD' => ['sardines in tomato sauce', 'case', 52_500, ['24 x 155 g', '48 x 155 g', '50 x 155 g', '100 x 155 g']],
        'COFF' => ['3-in-1 coffee', 'case', 36_075, ['60 sachets', '120 sachets', '240 sachets', '480 sachets']],
        'MILK' => ['evaporated milk', 'case', 61_250, ['12 x 370 ml', '24 x 370 ml', '48 x 370 ml', '96 x 370 ml']],
        'SOYS' => ['soy sauce', 'case', 18_900, ['6 x 1 L', '12 x 1 L', '24 x 1 L', '48 x 1 L']],
        'VINE' => ['cane vinegar', 'case', 15_750, ['6 x 1 L', '12 x 1 L', '24 x 1 L', '48 x 1 L']],
        'COIL' => ['cooking oil', 'case', 48_000, ['6 x 950 ml', '12 x 950 ml', '24 x 950 ml', '48 x 950 ml']],
        'SUGR' => ['washed sugar', 'sack', 39_900, ['5 kg', '10 kg', '25 kg', '50 kg']],
        'SOAP' => ['laundry powder', 'case', 22_325, ['36 x 70 g', '72 x 70 g', '144 x 70 g', '216 x 70 g']],
        'DISH' => ['dishwashing liquid', 'case', 33_600, ['12 x 250 ml', '24 x 250 ml', '48 x 250 ml', '72 x 250 ml']],
        'SHAM' => ['shampoo sachets', 'case', 27_450, ['120 x 12 ml', '240 x 12 ml', '360 x 12 ml', '480 x 12 ml']],
        'TISS' => ['bathroom tissue', 'pack', 19_500, ['12 rolls', '24 rolls', '48 rolls', '96 rolls']],
        'BISC' => ['butter biscuits', 'case', 25_200, ['10 x 250 g', '20 x 250 g', '40 x 250 g', '60 x 250 g']],
        'JUIC' => ['calamansi juice drink', 'case', 21_000, ['24 x 200 ml', '30 x 200 ml', '48 x 200 ml', '60 x 200 ml']],
        'WATR' => ['drinking water', 'case', 14_400, ['24 x 350 ml', '24 x 500 ml', '12 x 1 L', '6 x 6 L']],
    ];

    /** Made-up brands, with a price level in percent. */
    private const array BRANDS = ['Bukang Liwayway' => 118, 'Dalampasigan' => 100, 'Hardin ni Aya' => 109, 'Tres Islas' => 92, 'Payak' => 84];

    /** List => [min_qty => percent of base price]. Wholesale and key accounts cover part of the catalog. */
    private const array LISTS = [
        'Retail' => [1 => 98, 12 => 95],
        'Wholesale' => [1 => 95, 12 => 92, 48 => 88],
        'Key accounts' => [1 => 91, 24 => 87, 96 => 83],
    ];

    public function run(): void
    {
        $this->demoPassword();
        $admin = $this->login('admin');
        $warehouse = $this->login('warehouse');
        $warehouseId = $warehouse->warehouse_id ?? throw new RuntimeException('The demo warehouse user has no warehouse.');
        $existing = Product::query()->pluck('id', 'sku');

        // The shop opened before its first order (DemoHistorySeeder).
        $clock = Carbon::getTestNow();
        Carbon::setTestNow(now()->subDays(DemoHistorySeeder::DAYS + 18));

        try {
            foreach (array_chunk(self::products(), 20) as $chunk) {
                // A product and its opening stock are saved together, so a rerun never finds half of one.
                DB::transaction(function () use ($chunk, $existing, $admin, $warehouse, $warehouseId): void {
                    $received = [];

                    foreach ($chunk as [$data, $stock]) {
                        if ($existing->has($data['sku'])) {
                            continue;
                        }

                        $product = app(CreateProduct::class)->handle($data, $admin);
                        if ($stock > 0) {
                            $received[$product->id] = $stock;
                        }
                    }

                    if ($received !== []) {
                        app(ReceiveStock::class)->handle($warehouseId, $received, $warehouse);
                    }
                }, attempts: 3);
            }
            $this->stockSouth();
        } finally {
            Carbon::setTestNow($clock);
        }

        $this->priceLists();
    }

    /** @return list<array{array{sku: string, barcode: string, name: string, unit: string, base_price: Money, reorder_point: int}, int}> product and opening stock */
    public static function products(): array
    {
        $products = [];
        $n = 0;

        foreach (self::RANGE as $code => [$what, $unit, $price, $sizes]) {
            foreach (array_keys(self::BRANDS) as $b => $brand) {
                foreach ($sizes as $s => $size) {
                    $n++;
                    $reorder = [10, 20, 30, 50][$n % 4];
                    $products[] = [[
                        'sku' => sprintf('%s-%d%02d', $code, $b + 1, $s + 1),
                        'barcode' => self::ean13('200'.str_pad((string) $n, 9, '0', STR_PAD_LEFT)),
                        'name' => "{$brand} {$what}, {$size}",
                        'unit' => $unit,
                        // Bigger packs cost proportionally a little less. Integer arithmetic only.
                        'base_price' => Money::centavos(intdiv($price * self::BRANDS[$brand] * [100, 190, 370, 720][$s], 10_000)),
                        'reorder_point' => $reorder,
                    ], match (true) {
                        $n % 23 === 0 => 0,                          // sold out
                        $n % 9 === 0 => intdiv($reorder, 2),         // below the reorder point
                        default => $reorder * 2 + ($n * 37) % 400,
                    }];
                }
            }
        }

        return $products;
    }

    /** The south warehouse holds a third of the range, plus plenty of what the main one has sold out of. */
    public static function southQty(int $n, int $mainStock): int
    {
        return match (true) {
            $mainStock === 0 => 150,
            $n % 3 === 0 => 40 + ($n * 13) % 120,
            default => 0,
        };
    }

    /** Products that already have a movement there were stocked by an earlier run. */
    private function stockSouth(): void
    {
        $picker = $this->login('warehouse2');
        $southId = $picker->warehouse_id ?? throw new RuntimeException('The second demo warehouse user has no warehouse.');
        $products = Product::query()->pluck('id', 'sku');
        $stocked = StockMovement::query()->where('warehouse_id', $southId)->distinct()->pluck('product_id')->map(fn (mixed $id): int => is_numeric($id) ? (int) $id : 0)->flip();
        $lines = [];

        foreach (self::products() as $i => [$data, $stock]) {
            $id = $products->get($data['sku']);
            $qty = self::southQty($i + 1, $stock);
            if (is_numeric($id) && $qty > 0 && ! $stocked->has((int) $id)) {
                $lines[(int) $id] = $qty;
            }
        }

        foreach (array_chunk($lines, 20, preserve_keys: true) as $chunk) {
            app(ReceiveStock::class)->handle($southId, $chunk, $picker);
        }
    }

    /** Adds the check digit. Prefix 200 is reserved for in-store use, so no real product matches. */
    public static function ean13(string $digits): string
    {
        $sum = 0;
        foreach (str_split($digits) as $i => $d) {
            $sum += (int) $d * ($i % 2 === 0 ? 1 : 3);
        }

        return $digits.((10 - $sum % 10) % 10);
    }

    private function priceLists(): void
    {
        $codes = array_map(fn (array $p): string => $p[0]['sku'], self::products());
        $products = Product::query()->whereIn('sku', $codes)->orderBy('id')->get();

        foreach (self::LISTS as $name => $tiers) {
            DB::transaction(function () use ($name, $tiers, $products): void {
                $list = PriceList::query()->firstOrCreate(['name' => $name]);
                $have = PriceListItem::query()->where('price_list_id', $list->id)->get()->keyBy(fn (PriceListItem $i): string => "{$i->product_id}:{$i->min_qty}");
                $rows = [];

                foreach ($products as $i => $product) {
                    if ($name !== 'Retail' && $i % 5 === 4) {
                        continue; // not on this list: the base price applies
                    }

                    foreach ($tiers as $minQty => $percent) {
                        if (! $have->has("{$product->id}:{$minQty}")) {
                            $rows[] = ['price_list_id' => $list->id, 'product_id' => $product->id, 'min_qty' => $minQty, 'unit_price' => intdiv($product->base_price->centavos * $percent, 100), 'created_at' => now(), 'updated_at' => now()];
                        }
                    }
                }

                // SQL Server allows 2,100 parameters per statement; 6 columns x 200 rows stays under it.
                foreach (array_chunk($rows, 200) as $chunk) {
                    DB::table('price_list_items')->insert($chunk);
                }
            }, attempts: 3);
        }
    }

    private function login(string $name): User
    {
        return User::query()->where('email', $name.'@suki.test')->sole();
    }
}
