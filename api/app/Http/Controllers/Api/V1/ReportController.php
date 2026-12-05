<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\Reports\ArAging;
use App\Actions\Reports\SalesByCustomer;
use App\Domain\Money;
use App\Http\Controllers\Controller;
use App\Http\Requests\Reports\SalesReportRequest;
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
}
