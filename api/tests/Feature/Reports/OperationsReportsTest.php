<?php

declare(strict_types=1);

use App\Actions\Catalog\CreateProduct;
use App\Actions\Catalog\CreateWarehouse;
use App\Actions\Stock\PostStockMovement;
use App\Actions\Transfers\CreateTransfer;
use App\Actions\Transfers\ShipTransfer;
use App\Auth\Role;
use App\Domain\Money;
use App\Domain\Orders\OrderStatus;
use App\Domain\Stock\MovementType;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderLine;
use App\Models\Product;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    $this->admin = User::factory()->create(['role' => Role::Admin]);
    $this->manager = User::factory()->create(['role' => Role::SalesManager]);
    $this->as = function (User $user, string $uri): TestResponse {
        app('auth')->forgetGuards();

        return $this->actingAs($user, 'sanctum')->getJson("/api/v1/reports/{$uri}");
    };
});

it('lists low stock by warehouse, shortest first, with what transfers in transit bring', function () {
    $north = app(CreateWarehouse::class)->handle(['code' => 'NORTH', 'name' => 'North'], $this->admin);
    $south = app(CreateWarehouse::class)->handle(['code' => 'SOUTH', 'name' => 'South'], $this->admin);
    $product = function (string $sku, int $north, int $south): Product {
        $p = app(CreateProduct::class)->handle([...Product::factory()->raw(), 'sku' => $sku, 'reorder_point' => 10, 'base_price' => Money::centavos(100)], $this->admin);
        foreach ([['NORTH', $north], ['SOUTH', $south]] as [$code, $qty]) {
            if ($qty > 0) {
                app(PostStockMovement::class)->handle($p->id, (int) DB::table('warehouses')->where('code', $code)->value('id'), $qty, MovementType::Receipt, $this->admin);
            }
        }

        return $p;
    };
    $tea = $product('TEA', 6, 40);     // north: 4 short
    $rice = $product('RICE', 1, 40);   // north: 9 short
    $product('SALT', 30, 3);           // south: 7 short
    $old = $product('OLD', 0, 0);      // not for sale: left out
    Product::query()->whereKey($old->id)->update(['is_active' => false]);

    // 5 teas on their way north count as incoming; a planned transfer (not shipped) doesn't.
    $shipper = User::factory()->create(['role' => Role::Warehouse, 'warehouse_id' => $south->id]);
    $moving = app(CreateTransfer::class)->handle($south->id, $north->id, [$tea->id => 5], $this->admin);
    app(ShipTransfer::class)->handle($moving->id, $shipper);
    app(CreateTransfer::class)->handle($south->id, $north->id, [$rice->id => 5], $this->admin);

    $rows = ($this->as)($this->manager, 'low-stock')->assertOk()->json('data');
    $brief = array_map(fn (array $r) => [$r['warehouse_code'], $r['sku'], $r['on_hand'], $r['available'], $r['short'], $r['incoming']], $rows);
    expect($brief)->toBe([
        ['NORTH', 'RICE', 1, 1, 9, 0],
        ['NORTH', 'TEA', 6, 6, 4, 5],
        ['SOUTH', 'SALT', 3, 3, 7, 0],
    ]);
    expect(array_column(($this->as)($this->manager, "low-stock?warehouse_id={$south->id}")->json('data'), 'sku'))->toBe(['SALT']);
    ($this->as)($this->manager, 'low-stock?warehouse_id=99999999')->assertUnprocessable();
});

it('lists orders waiting for approval longer than the hours asked, oldest first', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-05 12:00:00', 'UTC'));
    $held = Customer::factory()->create(['name' => 'Held Co', 'is_on_hold' => true, 'hold_reason' => 'Overdue']);
    $fine = Customer::factory()->create(['name' => 'Fine Co']);
    $order = function (Customer $c, string $status, string $submitted, array $qtys = [1]): Order {
        $o = Order::factory()->create(['customer_id' => $c->id, 'status' => $status, 'submitted_at' => $submitted]);
        $o->forceFill(['total' => Money::centavos(50_000)])->save();
        foreach ($qtys as $qty) {
            OrderLine::factory()->create(['order_id' => $o->id, 'qty' => $qty]);
        }

        return $o;
    };
    $week = $order($held, OrderStatus::PendingApproval->value, '2026-11-28 12:00:00', [3, 4]);
    $day = $order($fine, OrderStatus::PendingApproval->value, '2026-12-04 11:00:00');
    $order($fine, OrderStatus::PendingApproval->value, '2026-12-05 01:00:00'); // 11 hours: not yet stale
    $order($fine, OrderStatus::Approved->value, '2026-11-01 00:00:00');       // decided

    $response = ($this->as)($this->manager, 'stale-pending')->assertOk();
    expect($response->json('meta.hours'))->toBe(24)
        ->and(array_column($response->json('data'), 'number'))->toBe([$week->number, $day->number])
        ->and($response->json('data.0'))->toMatchArray([
            'customer_name' => 'Held Co', 'customer_on_hold' => true, 'lines' => 2, 'units' => 7, 'waiting_hours' => 168,
            'total' => ['amount' => 50_000, 'formatted' => '₱500.00'], 'submitted_at' => '2026-11-28T12:00:00Z',
        ])
        ->and($response->json('data.1.waiting_hours'))->toBe(25);

    expect(array_column(($this->as)($this->manager, 'stale-pending?hours=100')->json('data'), 'number'))->toBe([$week->number])
        ->and(($this->as)($this->manager, 'stale-pending?hours=10')->json('data'))->toHaveCount(3);
    ($this->as)($this->manager, 'stale-pending?hours=0')->assertUnprocessable();
    ($this->as)($this->manager, 'stale-pending?hours=721')->assertUnprocessable();
});

it('is for admins and sales managers only', function () {
    ($this->as)($this->admin, 'low-stock')->assertOk();
    ($this->as)($this->admin, 'stale-pending')->assertOk();
    foreach ([Role::SalesRep, Role::Customer] as $role) {
        $user = User::factory()->create(['role' => $role, 'customer_id' => $role === Role::Customer ? Customer::factory()->create()->id : null]);
        ($this->as)($user, 'low-stock?warehouse_id=x')->assertForbidden();
        ($this->as)($user, 'stale-pending?hours=x')->assertForbidden();
    }
});
