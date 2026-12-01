<?php

declare(strict_types=1);

namespace App\Actions\Orders;

use App\Actions\Stock\StockAccess;
use App\Models\Order;
use App\Models\Product;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** The rules for an order's lines, and how they are stored. */
final class OrderLines
{
    public const int MAX = 200;

    public function __construct(private readonly StockAccess $stock) {}

    /** @param array<int, int> $lines productId => qty */
    public function check(array $lines): void
    {
        $this->stock->checkLines($lines, 1);

        if (count($lines) > self::MAX) {
            throw ValidationException::withMessages(['lines' => 'An order has at most '.self::MAX.' lines.']);
        }

        $this->checkActive($lines);
    }

    /** @param array<int, int> $lines productId => qty */
    public function checkActive(array $lines): void
    {
        /** @var list<int|string> $active */
        $active = Product::query()->whereIn('id', array_keys($lines))->where('is_active', true)->pluck('id')->all();
        $gone = array_diff(array_keys($lines), array_map(intval(...), $active));

        if ($gone !== []) {
            throw ValidationException::withMessages(['lines' => array_values(array_map(fn (int $id): string => "Product {$id} is not for sale.", $gone))]);
        }
    }

    /** @return array<int, int> productId => qty */
    public function of(Order $order): array
    {
        $lines = [];
        foreach ($order->lines()->orderBy('id')->get() as $line) {
            $lines[$line->product_id] = $line->qty;
        }

        return $lines;
    }

    /** @param array<int, int> $lines productId => qty */
    public function insert(Order $order, array $lines): void
    {
        $rows = [];
        foreach ($lines as $productId => $qty) {
            $rows[] = ['order_id' => $order->id, 'product_id' => $productId, 'qty' => $qty];
        }

        DB::table('order_lines')->insert($rows);
    }
}
