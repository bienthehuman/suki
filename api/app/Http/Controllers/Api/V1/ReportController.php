<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\Reports\ArAging;
use App\Actions\Reports\SalesByCustomer;
use App\Actions\Reports\StalePendingOrders;
use App\Domain\Money;
use App\Http\Controllers\Controller;
use App\Http\Requests\Reports\LowStockReportRequest;
use App\Http\Requests\Reports\SalesReportRequest;
use App\Http\Requests\Reports\StalePendingRequest;
use App\Support\Stock\LowStock;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class ReportController extends Controller
{
    /**
     * Sales by customer and month (admins, sales managers).
     *
     * Invoiced amounts, void invoices left out, per customer for each month from `from` to `to` (`YYYY-MM`, Manila time, at most 24 months; by default the last 12). Customers with the largest total come first.
     *
     * @response array{data: list<array{customer_id: int, customer_name: string, months: list<array{month: string, amount: Money}>, total: Money}>, meta: array{from: string, to: string, months: list<string>, totals: list<array{month: string, amount: Money}>, total: Money}}
     */
    public function sales(SalesReportRequest $request, SalesByCustomer $report): JsonResponse
    {
        [$from, $to] = $request->months();
        $result = $report->handle($from, $to, $this->actor($request));
        $byMonth = fn (array $amounts): array => array_map(fn (string $m): array => ['month' => $m, 'amount' => Money::centavos($amounts[$m])], $result['months']);

        return response()->json([
            'data' => array_map(fn (array $r): array => [
                'customer_id' => $r['customer_id'],
                'customer_name' => $r['customer_name'],
                'months' => $byMonth($r['months']),
                'total' => Money::centavos($r['total']),
            ], $result['rows']),
            'meta' => ['from' => $from, 'to' => $to, 'months' => $result['months'], 'totals' => $byMonth($result['totals']), 'total' => Money::centavos($result['total'])],
        ]);
    }

    /**
     * Accounts receivable aging (admins, sales managers).
     *
     * What each customer owes today (Manila) on unpaid, unvoided invoices, by days past the due date: `current` (not yet due), `days_1_30`, `days_31_60`, `days_61_90` and `over_90`. Customers who owe the most come first.
     *
     * @response array{data: list<array{customer_id: int, customer_name: string, invoices: int, current: Money, days_1_30: Money, days_31_60: Money, days_61_90: Money, over_90: Money, total: Money}>, meta: array{as_of: string, totals: array{invoices: int, current: Money, days_1_30: Money, days_31_60: Money, days_61_90: Money, over_90: Money, total: Money}}}
     *
     * @throws AuthorizationException
     */
    public function arAging(Request $request, ArAging $report): JsonResponse
    {
        $result = $report->handle($this->actor($request));
        $money = fn (array $r): array => [...$r, ...array_map(Money::centavos(...), array_intersect_key($r, array_flip([...ArAging::BUCKETS, 'total'])))];

        return response()->json([
            'data' => array_map($money, $result['rows']),
            'meta' => ['as_of' => $result['as_of'], 'totals' => $money($result['totals'])],
        ]);
    }

    /**
     * Low stock (admins, sales managers).
     *
     * What has less available (on hand minus reserved) than its reorder point, in active warehouses, for products still for sale: by warehouse, the shortest first. `short` is how far below the reorder point; `incoming` is what transfers in transit are bringing. `warehouse_id` keeps one warehouse.
     *
     * @response array{data: list<array{product_id: int, warehouse_id: int, warehouse_code: string, warehouse_name: string, sku: string, name: string, unit: string, on_hand: int, reserved: int, available: int, reorder_point: int, short: int, incoming: int}>}
     */
    public function lowStock(LowStockReportRequest $request, LowStock $stock): JsonResponse
    {
        return response()->json(['data' => $stock->rows($request->has('warehouse_id') ? $request->integer('warehouse_id') : null)]);
    }

    /**
     * Orders waiting for approval too long (admins, sales managers).
     *
     * Orders in `pending_approval` submitted at least `hours` ago (1–720, by default 24), oldest first, with how much stock they hold reserved (ADR 0002) and whether the customer is on hold.
     *
     * @response array{data: list<array{id: int, number: string, customer_id: int, customer_name: string, customer_on_hold: bool, total: Money, lines: int, units: int, submitted_at: string, waiting_hours: int}>, meta: array{hours: int}}
     */
    public function stalePending(StalePendingRequest $request, StalePendingOrders $report): JsonResponse
    {
        $rows = $report->handle($request->hours(), $this->actor($request));

        return response()->json([
            'data' => array_map(fn (array $o): array => [...$o, 'total' => Money::centavos($o['total']), 'submitted_at' => $o['submitted_at']->toIso8601ZuluString()], $rows),
            'meta' => ['hours' => $request->hours()],
        ]);
    }
}
