<?php

declare(strict_types=1);

namespace Tests\Concurrency;

use App\Actions\Catalog\CreateProduct;
use App\Actions\Catalog\CreateWarehouse;
use App\Actions\Stock\AdjustStock;
use App\Actions\Stock\ReceiveStock;
use App\Actions\Stock\RecordCount;
use App\Actions\Stock\ReverseMovement;
use App\Domain\Money;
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
}
