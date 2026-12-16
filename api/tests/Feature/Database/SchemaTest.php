<?php

declare(strict_types=1);

use App\Auth\Role;
use App\Domain\Money;
use App\Domain\Orders\OrderStatus;
use App\Domain\Orders\PickListStatus;
use App\Domain\Returns\ReturnStatus;
use App\Domain\Stock\MovementType;
use App\Domain\Transfers\TransferStatus;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\OrderLine;
use App\Models\PickList;
use App\Models\PickListLine;
use App\Models\PriceList;
use App\Models\PriceListItem;
use App\Models\Product;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/** A row the schema accepts, with its parents created. */
function validRow(string $table): array
{
    $make = fn (string $model) => $model::factory()->make()->getAttributes();

    return match ($table) {
        'customers' => $make(Customer::class),
        'users' => $make(User::class),
        'products' => $make(Product::class),
        'price_list_items' => $make(PriceListItem::class),
        'orders' => $make(Order::class),
        'order_lines' => [...$make(OrderLine::class), 'qty' => 3, 'unit_price' => 500, 'line_total' => 1_500],
        'pick_lists' => $make(PickList::class),
        'pick_list_lines' => [...$make(PickListLine::class), 'qty_picked' => 0],
        'invoices' => $make(Invoice::class),
        'stock_levels' => ['product_id' => Product::factory()->create()->id, 'warehouse_id' => Warehouse::factory()->create()->id, 'on_hand' => 5, 'reserved' => 5],
        'stock_movements' => ['product_id' => Product::factory()->create()->id, 'warehouse_id' => Warehouse::factory()->create()->id, 'qty' => 1, 'type' => 'adjustment', 'created_by' => User::factory()->create()->id, 'created_at' => now()],
        'number_sequences' => ['name' => 'order', 'period' => '2026', 'next_value' => 1],
        'stock_transfers' => ['number' => 'TR-'.fake()->unique()->numerify('######'), 'from_warehouse_id' => Warehouse::factory()->create()->id, 'to_warehouse_id' => Warehouse::factory()->create()->id, 'status' => 'open', 'created_by' => User::factory()->create()->id],
        'stock_transfer_lines' => ['stock_transfer_id' => DB::table('stock_transfers')->insertGetId(validRow('stock_transfers')), 'product_id' => Product::factory()->create()->id, 'qty' => 5, 'qty_received' => 4, 'lost_reason' => 'Torn'],
        'order_returns' => ['number' => 'RET-'.fake()->unique()->numerify('######'), 'order_id' => Order::factory()->create()->id, 'warehouse_id' => Warehouse::factory()->create()->id, 'status' => 'rejected', 'reason' => 'Wet', 'rejection_reason' => 'Not ours', 'recorded_by' => User::factory()->create()->id, 'decided_by' => User::factory()->create()->id, 'decided_at' => now()],
        'order_return_lines' => ['order_return_id' => DB::table('order_returns')->insertGetId(validRow('order_returns')), 'product_id' => Product::factory()->create()->id, 'qty' => 2],
        'idempotency_keys' => ['user_id' => User::factory()->create()->id, 'idempotency_key' => 'k', 'method' => 'POST', 'path' => '/x', 'request_hash' => str_repeat('a', 64), 'created_at' => now()],
        'import_runs' => ['type' => 'products', 'file_path' => 'f.csv', 'status' => 'pending', 'total_rows' => 10, 'imported_rows' => 9, 'failed_rows' => 1, 'created_by' => User::factory()->create()->id],
    };
}

/** Constraint => list of [table, values that break only that constraint]. */
function checkViolations(): array
{
    $user = fn () => User::factory()->create()->id;

    return [
        'customers_credit_limit_check' => [['customers', ['credit_limit' => -1]]],
        'customers_payment_terms_check' => [['customers', ['payment_terms_days' => -1]]],
        'users_role_check' => [['users', ['role' => 'root']]],
        'users_customer_check' => [['users', ['role' => 'customer']], ['users', ['customer_id' => fn () => Customer::factory()->create()->id]]],
        'users_warehouse_check' => [['users', ['role' => 'warehouse']], ['users', ['warehouse_id' => fn () => Warehouse::factory()->create()->id]]],
        'products_base_price_check' => [['products', ['base_price' => -1]]],
        'products_reorder_point_check' => [['products', ['reorder_point' => -1]]],
        'price_list_items_min_qty_check' => [['price_list_items', ['min_qty' => 0]]],
        'price_list_items_unit_price_check' => [['price_list_items', ['unit_price' => -1]]],
        'stock_levels_quantities_check' => [['stock_levels', ['reserved' => 6]], ['stock_levels', ['reserved' => -1]], ['stock_levels', ['on_hand' => -1, 'reserved' => -1]]],
        'stock_movements_type_check' => [['stock_movements', ['type' => 'magic']]],
        'stock_movements_qty_check' => [['stock_movements', ['qty' => 0]]],
        'stock_movements_sign_check' => [['stock_movements', ['type' => 'receipt', 'qty' => -1]], ['stock_movements', ['type' => 'return', 'qty' => -1]], ['stock_movements', ['type' => 'shipment']]],
        'stock_movements_reversal_check' => [['stock_movements', ['type' => 'count', 'reverses_movement_id' => fn () => DB::table('stock_movements')->insertGetId(validRow('stock_movements'))]]],
        'orders_status_check' => [['orders', ['status' => 'submitted']]],
        'orders_subtotal_check' => [['orders', ['subtotal' => -1]]],
        'orders_total_check' => [['orders', ['total' => -1]]],
        'order_lines_qty_check' => [['order_lines', ['qty' => 0, 'line_total' => 0]], ['order_lines', ['qty' => -1, 'line_total' => -500]]],
        'order_lines_price_check' => [['order_lines', ['line_total' => 1_501]], ['order_lines', ['unit_price' => null]], ['order_lines', ['line_total' => null]], ['order_lines', ['unit_price' => -1, 'line_total' => -3]]],
        'pick_lists_status_check' => [['pick_lists', ['status' => 'lost']]],
        'pick_lists_voided_check' => [['pick_lists', ['status' => 'voided']], ['pick_lists', ['voided_at' => '2026-01-01 00:00:00']]],
        'pick_list_lines_qty_to_pick_check' => [['pick_list_lines', ['qty_to_pick' => 0]]],
        'pick_list_lines_qty_picked_check' => [['pick_list_lines', ['qty_picked' => 2]], ['pick_list_lines', ['qty_picked' => -1]]],
        'pick_list_lines_pick_source_check' => [['pick_list_lines', ['pick_source' => 'radio']]],
        'invoices_amount_check' => [['invoices', ['amount' => -1]]],
        'invoices_paid_check' => [['invoices', ['paid_at' => '2026-01-01 00:00:00']], ['invoices', ['paid_recorded_by' => $user]]],
        'invoices_voided_check' => [['invoices', ['voided_at' => '2026-01-01 00:00:00']], ['invoices', ['void_reason' => 'x']]],
        'invoices_paid_or_voided_check' => [['invoices', ['paid_at' => '2026-01-01 00:00:00', 'paid_recorded_by' => $user, 'voided_at' => '2026-01-02 00:00:00', 'void_reason' => 'x']]],
        'number_sequences_next_value_check' => [['number_sequences', ['next_value' => 0]]],
        'stock_transfers_status_check' => [['stock_transfers', ['status' => 'lost']]],
        'stock_transfers_warehouses_check' => [['stock_transfers', ['to_warehouse_id' => fn () => DB::table('warehouses')->max('id') - 1]]],
        'stock_transfers_stages_check' => [['stock_transfers', ['shipped_at' => '2026-01-01 00:00:00']], ['stock_transfers', ['status' => 'in_transit']], ['stock_transfers', ['received_at' => '2026-01-01 00:00:00']], ['stock_transfers', ['status' => 'cancelled']]],
        'stock_transfer_lines_qty_check' => [['stock_transfer_lines', ['qty' => 0, 'qty_received' => null, 'lost_reason' => null]]],
        'stock_transfer_lines_received_check' => [['stock_transfer_lines', ['qty_received' => -1]]],
        'stock_transfer_lines_lost_check' => [['stock_transfer_lines', ['lost_reason' => null]], ['stock_transfer_lines', ['qty_received' => 5]], ['stock_transfer_lines', ['qty_received' => null]]],
        'import_runs_status_check' => [['import_runs', ['status' => 'lost']]],
        'order_returns_status_check' => [['order_returns', ['status' => 'lost', 'rejection_reason' => null]]],
        'order_returns_decided_check' => [['order_returns', ['decided_at' => null]], ['order_returns', ['decided_by' => null]], ['order_returns', ['status' => 'pending', 'rejection_reason' => null]]],
        'order_returns_rejection_check' => [['order_returns', ['rejection_reason' => null]], ['order_returns', ['status' => 'approved']]],
        'order_return_lines_qty_check' => [['order_return_lines', ['qty' => 0]]],
        'import_runs_rows_check' => [['import_runs', ['imported_rows' => 10]], ['import_runs', ['imported_rows' => -1]], ['import_runs', ['failed_rows' => -1]]],
    ];
}

const TABLES = ['customers', 'users', 'products', 'price_list_items', 'stock_levels', 'stock_movements', 'orders', 'order_lines', 'pick_lists', 'pick_list_lines', 'invoices', 'number_sequences', 'idempotency_keys', 'import_runs', 'stock_transfers', 'stock_transfer_lines', 'order_returns', 'order_return_lines'];

it('accepts a valid row', function (string $table) {
    expect(DB::table($table)->insert(validRow($table)))->toBeTrue();
})->with(TABLES);

it('rejects rows that break a CHECK', function (string $constraint) {
    foreach (checkViolations()[$constraint] as [$table, $bad]) {
        $row = [...validRow($table), ...array_map(fn ($v) => $v instanceof Closure ? $v() : $v, $bad)];

        expect(fn () => DB::transaction(fn () => DB::table($table)->insert($row)))->toThrow(QueryException::class, $constraint);
    }
})->with(array_keys(checkViolations()));

it('has a test for every CHECK in the database, and no others', function () {
    $owner = DB::connection('owner');
    $names = array_column($owner->select(match ($owner->getDriverName()) {
        'mysql', 'mariadb' => 'SELECT constraint_name AS name FROM information_schema.check_constraints WHERE constraint_schema = DATABASE()',
        'pgsql' => "SELECT conname AS name FROM pg_constraint WHERE contype = 'c' AND connamespace = 'public'::regnamespace",
        'sqlsrv' => 'SELECT name FROM sys.check_constraints',
    }), 'name');
    // MariaDB adds a json_valid() check named after each JSON column.
    $names = array_values(array_filter($names, fn (string $n) => str_ends_with($n, '_check')));

    expect($names)->toEqualCanonicalizing(array_keys(checkViolations()));
});

it('rejects duplicates', function (string $table, array $columns) {
    $row = validRow($table);
    DB::table($table)->insert($row);
    $again = [...validRow($table), ...array_intersect_key($row, array_flip($columns))];

    expect(fn () => DB::transaction(fn () => DB::table($table)->insert($again)))->toThrow(UniqueConstraintViolationException::class);
})->with([
    ['customers', ['code']], ['users', ['email']], ['products', ['sku']], ['products', ['barcode']],
    ['price_list_items', ['price_list_id', 'product_id', 'min_qty']], ['stock_levels', ['product_id', 'warehouse_id']],
    ['orders', ['number']], ['order_lines', ['order_id', 'product_id']], ['pick_lists', ['order_id']],
    ['pick_list_lines', ['order_line_id']], ['invoices', ['number']], ['number_sequences', ['name', 'period']],
    ['idempotency_keys', ['user_id', 'idempotency_key']], ['stock_transfers', ['number']], ['stock_transfer_lines', ['stock_transfer_id', 'product_id']],
    ['order_returns', ['number']], ['order_return_lines', ['order_return_id', 'product_id']],
]);

it('allows every value of each enum', function () {
    foreach (OrderStatus::cases() as $s) {
        expect(DB::table('orders')->insert([...validRow('orders'), 'status' => $s->value]))->toBeTrue();
    }
    foreach (PickListStatus::cases() as $s) {
        expect(DB::table('pick_lists')->insert([...validRow('pick_lists'), 'status' => $s->value, 'voided_at' => $s === PickListStatus::Voided ? now() : null]))->toBeTrue();
    }
    foreach (MovementType::cases() as $t) {
        expect(DB::table('stock_movements')->insert([...validRow('stock_movements'), 'type' => $t->value, 'qty' => in_array($t, [MovementType::Shipment, MovementType::TransferOut], true) ? -1 : 1]))->toBeTrue();
    }
    foreach (TransferStatus::cases() as $s) {
        $stages = ['shipped_at' => in_array($s, [TransferStatus::InTransit, TransferStatus::Received], true) ? now() : null, 'received_at' => $s === TransferStatus::Received ? now() : null, 'cancelled_at' => $s === TransferStatus::Cancelled ? now() : null];
        expect(DB::table('stock_transfers')->insert([...validRow('stock_transfers'), 'status' => $s->value, ...$stages]))->toBeTrue();
    }
    foreach (ReturnStatus::cases() as $s) {
        $decided = $s === ReturnStatus::Pending ? ['decided_by' => null, 'decided_at' => null] : [];
        expect(DB::table('order_returns')->insert([...validRow('order_returns'), 'status' => $s->value, 'rejection_reason' => $s === ReturnStatus::Rejected ? 'Not ours' : null, ...$decided]))->toBeTrue();
    }
    foreach (Role::cases() as $r) {
        expect(User::factory()->role($r)->create()->refresh()->role)->toBe($r);
    }
});

it('refuses orphans and deleting a referenced row', function () {
    expect(fn () => DB::transaction(fn () => DB::table('order_lines')->insert([...validRow('order_lines'), 'product_id' => 999_999])))->toThrow(QueryException::class);

    $line = OrderLine::factory()->create();
    expect(fn () => DB::transaction(fn () => DB::table('orders')->where('id', $line->order_id)->delete()))->toThrow(QueryException::class);
});

it('keeps every append-only table append-only for the app role', function (string $table) {
    if ($table === 'stock_reversals') {
        $movement = fn () => DB::table('stock_movements')->insertGetId(validRow('stock_movements'));
        DB::table($table)->insert(['movement_id' => $movement(), 'reversal_id' => $movement()]);
        $row = DB::table($table);
        $change = ['reversal_id' => $movement()];
    } else {
        $row = DB::table($table)->where('id', DB::table($table)->insertGetId($table === 'audit_logs' ? ['action' => 'x', 'subject_type' => 'x'] : validRow($table)));
        $change = ['created_at' => now()];
    }

    foreach ([fn () => $row->update($change), fn () => $row->delete()] as $write) {
        expect(fn () => DB::transaction($write))->toThrow(QueryException::class, 'denied');
    }
})->with(['audit_logs', 'stock_movements', 'stock_reversals']);

it('covers every append-only table above', fn () => expect(config('database.append_only'))->toBe(['audit_logs', 'stock_movements', 'stock_reversals']));

it('lets the app role post a reversal, which references an append-only row', function () {
    $row = validRow('stock_movements');
    $id = DB::table('stock_movements')->insertGetId($row);

    expect(DB::table('stock_movements')->insert([...$row, 'qty' => -1, 'reverses_movement_id' => $id]))->toBeTrue();
});

it('lets the conditional reservation update do its arithmetic below zero', function () {
    DB::table('stock_levels')->insert($row = validRow('stock_levels'));
    $level = fn () => DB::table('stock_levels')->where('product_id', $row['product_id']);

    expect($level()->whereRaw('on_hand - reserved >= ?', [1])->increment('reserved', 1))->toBe(0)
        ->and($level()->whereRaw('reserved - on_hand - 1 < 0')->count())->toBe(1);
});

it('round-trips money exactly, at the largest size', function () {
    $product = Product::factory()->create(['base_price' => Money::centavos(PHP_INT_MAX)]);

    expect($product->refresh()->base_price->centavos)->toBe(PHP_INT_MAX);
    expect(fn () => $product->base_price = 19.99)->toThrow(InvalidArgumentException::class);
    expect(OrderLine::factory()->create()->refresh()->unit_price)->toBeNull();
});

it('normalises SKUs, barcodes and warehouse codes', function () {
    $p = Product::factory()->create(['sku' => ' abc-1 ', 'barcode' => 'x9'])->refresh();

    expect([$p->sku, $p->barcode, Warehouse::factory()->create(['code' => 'main'])->code])->toBe(['ABC-1', 'X9', 'MAIN']);
});

it('creates every model from its factory', function (string $model) {
    expect($model::factory()->create()->refresh())->toBeInstanceOf(Model::class);
})->with([Warehouse::class, Product::class, PriceList::class, PriceListItem::class, Order::class, OrderLine::class, PickList::class, PickListLine::class, Invoice::class, Customer::class]);

it('keeps a pick line on its own order', function () {
    $line = PickListLine::factory()->create();

    expect($line->orderLine->order_id)->toBe(PickList::query()->find($line->pick_list_id)->order_id);
});

it('gives every documented integer attribute as an integer (SQL Server returns BIGINT as a string)', function (string $model) {
    preg_match_all('/@property int(\|null)? \$(\w+)/', (string) (new ReflectionClass($model))->getDocComment(), $m);
    $row = $model::factory()->create()->refresh();

    foreach ($m[2] as $i => $name) {
        if ($m[1][$i] === '' || $row->{$name} !== null) {
            expect($row->{$name})->toBeInt("{$model}::{$name}");
        }
    }
})->with([Warehouse::class, Product::class, PriceListItem::class, Order::class, OrderLine::class, PickList::class, PickListLine::class, Invoice::class, Customer::class, User::class]);

it('runs SQL Server with READ COMMITTED SNAPSHOT exactly when asked, so its CI job tests what it says', function () {
    $on = (bool) DB::selectOne('SELECT is_read_committed_snapshot_on AS is_on FROM sys.databases WHERE name = DB_NAME()')->is_on;

    expect($on)->toBe((bool) config('database.connections.sqlsrv.read_committed_snapshot'));
})->skip(fn (): bool => config('database.app_connection') !== 'sqlsrv', 'SQL Server only');
