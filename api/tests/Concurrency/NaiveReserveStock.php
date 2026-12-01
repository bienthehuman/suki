<?php

declare(strict_types=1);

namespace Tests\Concurrency;

use App\Domain\Stock\InsufficientStock;
use Illuminate\Support\Facades\DB;

/**
 * The obvious way to reserve stock, kept only so T1 can show why it is wrong:
 * read what's available, decide, then write. Never use it. ReserveStock is the
 * real one. The pause stands for the work a request does between the two steps
 * (pricing, a credit check, a slow network); it only makes the race easy to see.
 */
final class NaiveReserveStock
{
    public const int PAUSE_MS = 200;

    /** Writes the total it worked out, so the last writer wins and the CHECK sees nothing wrong. */
    public function overwrite(int $warehouse, int $product, int $qty, int $read): void
    {
        DB::table('stock_levels')->where('product_id', $product)->where('warehouse_id', $warehouse)->update(['reserved' => $read + $qty]);
    }

    /** Adds to whatever is there now. Better, but only the CHECK stops it, as a 500 instead of a 409. */
    public function increment(int $warehouse, int $product, int $qty, int $read): void
    {
        DB::table('stock_levels')->where('product_id', $product)->where('warehouse_id', $warehouse)->increment('reserved', $qty);
    }

    /** @return int what was reserved when it looked */
    public function decide(int $warehouse, int $product, int $qty): int
    {
        $row = DB::table('stock_levels')->where('product_id', $product)->where('warehouse_id', $warehouse)->sole();

        if ((int) $row->on_hand - (int) $row->reserved < $qty) {
            throw new InsufficientStock;
        }
        usleep(self::PAUSE_MS * 1_000);

        return (int) $row->reserved;
    }
}
