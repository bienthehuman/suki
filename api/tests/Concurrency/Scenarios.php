<?php

declare(strict_types=1);

namespace Tests\Concurrency;

use App\Actions\Catalog\CreateProduct;
use App\Actions\Catalog\CreateWarehouse;
use App\Actions\Credit\CheckCredit;
use App\Actions\Credit\CustomerTransaction;
use App\Actions\Pricing\PriceOrder;
use App\Actions\Pricing\QuoteOrder;
use App\Actions\Stock\AdjustStock;
use App\Actions\Stock\ReceiveStock;
use App\Actions\Stock\RecordCount;
use App\Actions\Stock\ReleaseStock;
use App\Actions\Stock\ReserveStock;
use App\Actions\Stock\ReverseMovement;
use App\Domain\Credit\LockedCustomer;
use App\Domain\Money;
use App\Domain\Orders\OrderStatus;
use App\Domain\Stock\InsufficientStock;
use App\Models\Order;
use App\Models\StockMovement;
use App\Models\User;
use App\Support\Stock\StockReconciler;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** What a worker can do. Each runs in its own process. */
final class Scenarios
{
    /** @param list<array{int, int}> $lines in the order given, which JSON objects would not guarantee */
    public static function receive(int $warehouse, array $lines, int $user, int $times = 1): void
    {
        for ($i = 0; $i < $times; $i++) {
            app(ReceiveStock::class)->handle($warehouse, array_column($lines, 1, 0), User::query()->findOrFail($user));
        }
    }

    public static function adjust(int $warehouse, int $product, int $qty, int $user): void
    {
        app(AdjustStock::class)->handle($warehouse, $product, $qty, 'race', User::query()->findOrFail($user));
    }

    public static function count(int $warehouse, int $product, int $counted, int $user): void
    {
        app(RecordCount::class)->handle($warehouse, [$product => $counted], User::query()->findOrFail($user));
    }

    public static function reverse(int $movement, int $user): void
    {
        app(ReverseMovement::class)->handle($movement, 'race', User::query()->findOrFail($user));
    }

    /** Reverses inside a transaction whose MySQL snapshot predates everyone's work. */
    public static function reverseWithOldSnapshot(int $movement, int $user): void
    {
        DB::transaction(function () use ($movement, $user): void {
            StockMovement::query()->count();
            usleep(400_000);
            self::reverse($movement, $user);
        }, attempts: 3); // MariaDB refuses a stale snapshot and asks for a retry
    }

    public static function product(int $i, int $user): void
    {
        app(CreateProduct::class)->handle(['sku' => "race-{$i}", 'barcode' => "race-{$i}", 'name' => 'x', 'unit' => 'pc', 'base_price' => Money::zero()], User::query()->findOrFail($user));
    }

    public static function warehouse(int $i, int $user): void
    {
        app(CreateWarehouse::class)->handle(['code' => "race-{$i}", 'name' => 'x'], User::query()->findOrFail($user));
    }

    public static function reconcile(int $times): void
    {
        for ($i = 0; $i < $times; $i++) {
            if (($drift = app(StockReconciler::class)->drift()) !== []) {
                throw new RuntimeException('false drift '.json_encode($drift));
            }
        }
    }

    /**
     * Reserves and makes the order that holds it, as SubmitOrder will (1.6).
     *
     * @param  list<array{int, int}>  $lines  in the order given
     */
    public static function order(string $number, int $warehouse, array $lines, int $customer, int $user, int $times = 1, int $attempts = 3): void
    {
        for ($i = 0; $i < $times; $i++) {
            DB::transaction(function () use ($number, $i, $warehouse, $lines, $customer, $user): void {
                app(ReserveStock::class)->handle($warehouse, array_column($lines, 1, 0));
                self::record("{$number}-{$i}", $warehouse, $lines, $customer, $user);
            }, $attempts);
        }
    }

    /** Orders inside a transaction whose MySQL snapshot predates everyone's work. */
    public static function orderWithOldSnapshot(string $number, int $warehouse, int $product, int $customer, int $user): void
    {
        $try = 0;
        DB::transaction(function () use ($number, $warehouse, $product, $customer, $user, &$try): void {
            StockMovement::query()->count();
            usleep($try++ === 0 ? 400_000 : 0);
            app(ReserveStock::class)->handle($warehouse, [$product => 1]);
            self::record($number, $warehouse, [[$product, 1]], $customer, $user);
        }, attempts: 3);
    }

    /**
     * @param  'overwrite'|'increment'  $how
     * @param  'before'|'inside'  $check  whether stock is checked before the transaction or inside it
     */
    public static function naiveOrder(string $how, string $check, string $number, int $warehouse, int $product, int $customer, int $user): void
    {
        $naive = new NaiveReserveStock;
        $read = $check === 'before' ? $naive->decide($warehouse, $product, 1) : null;

        DB::transaction(function () use ($naive, $how, $read, $number, $warehouse, $product, $customer, $user): void {
            $naive->{$how}($warehouse, $product, 1, $read ?? $naive->decide($warehouse, $product, 1));
            self::record($number, $warehouse, [[$product, 1]], $customer, $user);
        }, attempts: 3);
    }

    /**
     * Orders and cancels, over and over. Running out is fine here; a deadlock isn't.
     *
     * @param  list<array{int, int}>  $lines  in the order given
     */
    public static function orderAndCancel(string $number, int $warehouse, array $lines, int $customer, int $user, int $times): void
    {
        for ($i = 0; $i < $times; $i++) {
            try {
                self::order("{$number}-{$i}", $warehouse, $lines, $customer, $user, attempts: 1);
            } catch (InsufficientStock) {
                continue;
            }
            DB::transaction(function () use ($number, $i, $warehouse, $lines): void {
                app(ReleaseStock::class)->handle($warehouse, array_column($lines, 1, 0));
                DB::table('orders')->where('number', "{$number}-{$i}-0")->update(['status' => OrderStatus::Cancelled]);
            }, attempts: 1);
        }
    }

    /** Submits a draft in the order SubmitOrder will (1.6): lock the customer, reserve, quote, check credit, write. */
    public static function submit(int $orderId, int $customerId, int $warehouse, int $product): void
    {
        app(CustomerTransaction::class)->run($customerId, function (LockedCustomer $locked) use ($orderId, $warehouse, $product): void {
            app(ReserveStock::class)->handle($warehouse, [$product => 1]);
            $order = Order::query()->lockForUpdate()->findOrFail($orderId);
            $quote = app(QuoteOrder::class)->handle($order, $locked->customer);
            $decision = app(CheckCredit::class)->handle($locked, $quote->total);
            app(PriceOrder::class)->handle($order, $quote); // writes only after the credit check
            $order->update(['status' => $decision->status]);
        });
    }

    /** @param list<array{int, int}> $lines */
    private static function record(string $number, int $warehouse, array $lines, int $customer, int $user): void
    {
        $order = DB::table('orders')->insertGetId(['number' => $number, 'customer_id' => $customer, 'warehouse_id' => $warehouse, 'status' => OrderStatus::Approved, 'placed_by' => $user]);
        DB::table('order_lines')->insert(array_map(fn (array $line): array => ['order_id' => $order, 'product_id' => $line[0], 'qty' => $line[1]], $lines));
    }
}
