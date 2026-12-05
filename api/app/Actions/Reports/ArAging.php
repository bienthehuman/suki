<?php

declare(strict_types=1);

namespace App\Actions\Reports;

use App\Auth\Permission;
use App\Models\User;
use App\Reports\ReportQueries;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Gate;

/** What each customer owes today on open invoices, by how late it is, biggest debtor first. */
final class ArAging
{
    public const array BUCKETS = ['current', 'days_1_30', 'days_31_60', 'days_61_90', 'over_90'];

    public function __construct(private readonly ReportQueries $queries) {}

    /** @return array{as_of: string, rows: list<array{customer_id: int, customer_name: string, invoices: int, current: int, days_1_30: int, days_31_60: int, days_61_90: int, over_90: int, total: int}>, totals: array{invoices: int, current: int, days_1_30: int, days_31_60: int, days_61_90: int, over_90: int, total: int}} */
    public function handle(User $actor): array
    {
        Gate::forUser($actor)->authorize(Permission::ReportsView->value);

        $asOf = CarbonImmutable::now(SalesByCustomer::ZONE)->startOfDay();
        $rows = Ranking::biggestFirst($this->queries->arAging($asOf));

        $totals = ['invoices' => 0, 'current' => 0, 'days_1_30' => 0, 'days_31_60' => 0, 'days_61_90' => 0, 'over_90' => 0, 'total' => 0];
        foreach ($rows as $row) {
            foreach (array_keys($totals) as $key) {
                $totals[$key] += $row[$key];
            }
        }

        return ['as_of' => $asOf->format('Y-m-d'), 'rows' => $rows, 'totals' => $totals];
    }
}
