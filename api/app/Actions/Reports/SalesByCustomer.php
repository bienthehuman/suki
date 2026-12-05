<?php

declare(strict_types=1);

namespace App\Actions\Reports;

use App\Auth\Permission;
use App\Models\User;
use App\Reports\ReportQueries;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Gate;

/**
 * Invoiced sales per customer for each Manila month in a range, biggest customer first.
 * Void invoices don't count; months with no sales are zero.
 */
final class SalesByCustomer
{
    public const string ZONE = 'Asia/Manila';

    public function __construct(private readonly ReportQueries $queries) {}

    /**
     * @param  string  $from  first month, "2026-01"
     * @param  string  $to  last month, inclusive
     * @return array{months: list<string>, rows: list<array{customer_id: int, customer_name: string, months: array<string, int>, total: int}>, totals: array<string, int>, total: int}
     */
    public function handle(string $from, string $to, User $actor): array
    {
        Gate::forUser($actor)->authorize(Permission::ReportsView->value);

        $start = CarbonImmutable::createFromFormat('!Y-m', $from, self::ZONE);
        $last = CarbonImmutable::createFromFormat('!Y-m', $to, self::ZONE);
        assert($start instanceof CarbonImmutable && $last instanceof CarbonImmutable);

        $months = [];
        for ($m = $start; $m <= $last; $m = $m->addMonth()) {
            $months[] = $m->format('Y-m');
        }
        $zero = array_fill_keys($months, 0);

        $rows = [];
        foreach ($this->queries->salesByCustomerMonth($start->utc(), $last->addMonth()->utc()) as $r) {
            $rows[$r['customer_id']] ??= ['customer_id' => $r['customer_id'], 'customer_name' => $r['customer_name'], 'months' => $zero, 'total' => 0];
            $rows[$r['customer_id']]['months'][$r['month']] = $r['amount'];
            $rows[$r['customer_id']]['total'] += $r['amount'];
        }
        $rows = Ranking::biggestFirst(array_values($rows));

        $totals = $zero;
        foreach ($rows as $row) {
            foreach ($row['months'] as $month => $amount) {
                $totals[$month] += $amount;
            }
        }

        return ['months' => $months, 'rows' => $rows, 'totals' => $totals, 'total' => array_sum($totals)];
    }
}
