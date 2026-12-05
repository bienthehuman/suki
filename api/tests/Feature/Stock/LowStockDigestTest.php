<?php

declare(strict_types=1);

use App\Actions\Catalog\CreateProduct;
use App\Actions\Catalog\CreateWarehouse;
use App\Actions\Stock\PostStockMovement;
use App\Auth\Role;
use App\Domain\Money;
use App\Domain\Stock\MovementType;
use App\Jobs\SendLowStockDigest;
use App\Mail\LowStockDigest;
use App\Models\Product;
use App\Models\User;
use App\Models\Warehouse;
use App\Support\Stock\LowStock;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    $this->admin = User::factory()->create(['role' => Role::Admin]);
    $this->north = app(CreateWarehouse::class)->handle(['code' => 'NORTH', 'name' => 'North'], $this->admin);
    $this->south = app(CreateWarehouse::class)->handle(['code' => 'SOUTH', 'name' => 'South'], $this->admin);
    $this->staff = fn (Warehouse $w, bool $active = true): User => User::factory()->create(['role' => Role::Warehouse, 'warehouse_id' => $w->id, 'is_active' => $active]);

    /** A product with a reorder point of 10 and this much stock in each warehouse. */
    $this->product = function (string $sku, int $north, int $south): Product {
        $product = app(CreateProduct::class)->handle([...Product::factory()->raw(), 'sku' => $sku, 'reorder_point' => 10, 'base_price' => Money::centavos(98_765)], $this->admin);
        foreach ([[$this->north, $north], [$this->south, $south]] as [$warehouse, $qty]) {
            if ($qty > 0) {
                app(PostStockMovement::class)->handle($product->id, $warehouse->id, $qty, MovementType::Receipt, $this->admin);
            }
        }

        return $product;
    };

    /** Who was emailed, and the SKUs each was told about per warehouse code. */
    $this->sent = function (): array {
        $sent = [];
        Mail::assertQueued(LowStockDigest::class, function (LowStockDigest $mail) use (&$sent): bool {
            foreach ($mail->to as $to) {
                $sent[$to['address']] = array_column(array_map(fn (array $w) => [$w['code'], array_column($w['rows'], 'sku')], $mail->warehouses), 1, 0);
            }

            return true;
        });

        return $sent;
    };
});

it('emails admins every warehouse and warehouse staff their own, shortest first', function () {
    Mail::fake();
    ($this->product)('LOW-BOTH', 2, 9);    // low in both: 8 and 1 short
    ($this->product)('LOW-NORTH', 0, 50);  // 10 short in the north
    ($this->product)('FINE', 10, 10);      // at its reorder point is not below it
    $north = ($this->staff)($this->north);
    $south = ($this->staff)($this->south);
    $away = ($this->staff)($this->north, active: false);
    $retired = User::factory()->create(['role' => Role::Admin, 'is_active' => false]);
    User::factory()->create(['role' => Role::SalesManager]);

    app()->call([new SendLowStockDigest, 'handle']);

    expect(($this->sent)())->toEqual([
        $this->admin->email => ['NORTH' => ['LOW-NORTH', 'LOW-BOTH'], 'SOUTH' => ['LOW-BOTH']],
        $north->email => ['NORTH' => ['LOW-NORTH', 'LOW-BOTH']],
        $south->email => ['SOUTH' => ['LOW-BOTH']],
    ])->not->toHaveKeys([$away->email, $retired->email]);
});

it('leaves out products no longer for sale and closed warehouses, and sends nothing when nothing is low', function () {
    Mail::fake();
    $old = ($this->product)('OLD', 0, 50);
    ($this->product)('SOUTH-LOW', 50, 0);
    Product::query()->whereKey($old->id)->update(['is_active' => false]);
    DB::table('warehouses')->where('id', $this->south->id)->update(['is_active' => false]);
    ($this->staff)($this->south);

    app()->call([new SendLowStockDigest, 'handle']);
    Mail::assertNothingQueued();

    DB::table('warehouses')->where('id', $this->south->id)->update(['is_active' => true]);
    app()->call([new SendLowStockDigest, 'handle']);
    expect(($this->sent)())->toHaveCount(2)->each->toBe(['SOUTH' => ['SOUTH-LOW']]);
});

it('lists the first 50 of a warehouse, counts the rest, links the low-stock page and shows no prices', function () {
    config(['app.web_url' => 'https://web.example']);
    foreach (range(1, 52) as $i) {
        ($this->product)(sprintf('P-%03d', $i), $i % 10, 50);
    }
    ($this->product)('PIPE|SKU', 0, 50);
    $mail = new LowStockDigest(app(LowStock::class)->byWarehouse());

    expect($mail->envelope()->subject)->toBe('Low stock: 53 products in North');
    $html = $mail->render();
    preg_match_all('/<td align="left"[^>]*>(P-\d{3}|PIPE\|SKU)<\/td>/', $html, $skus);
    expect($skus[1])->toHaveCount(LowStockDigest::SHOWN)
        ->and(array_slice($skus[1], 0, 6))->toBe(['P-010', 'P-020', 'P-030', 'P-040', 'P-050', 'PIPE|SKU']) // shortest first, then by SKU; a pipe doesn't split its cell
        ->and($html)->toContain('And 3 more in NORTH.')
        ->and($html)->not->toContain('987.65')->not->toContain('₱')
        ->toContain('https://web.example/stock?low=1');

    // Two warehouses, and the overflow line.
    $both = new LowStockDigest([
        ['id' => 1, 'code' => 'A', 'name' => 'A', 'rows' => array_fill(0, 53, ['sku' => 'X', 'name' => 'X', 'unit' => 'case', 'available' => 0, 'reorder_point' => 1])],
        ['id' => 2, 'code' => 'B', 'name' => 'B', 'rows' => [['sku' => 'Y', 'name' => 'Y', 'unit' => 'case', 'available' => 0, 'reorder_point' => 1]]],
    ]);
    expect($both->envelope()->subject)->toBe('Low stock: 54 products in 2 warehouses')
        ->and($both->render())->toContain('And 3 more in A.');
});

it('is queued by stock:low-digest, each morning at 7 in Manila', function () {
    Queue::fake();
    $this->artisan('stock:low-digest')->assertSuccessful();
    Queue::assertPushed(SendLowStockDigest::class, 1);

    $event = collect(app(Schedule::class)->events())->first(fn ($e) => str_contains((string) $e->command, 'stock:low-digest'));
    expect($event)->not->toBeNull()
        ->and($event->expression)->toBe('0 7 * * *')
        ->and($event->timezone)->toBe('Asia/Manila');
});
