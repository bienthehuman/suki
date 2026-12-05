<?php

declare(strict_types=1);

namespace App\Reports;

use Carbon\CarbonImmutable;

/**
 * The reports' SQL, the one place dialect-specific SQL is allowed (ADR 0006). Each dialect
 * has its own files in sql/<dialect>/; ReportResultsTest proves they give identical results.
 * Rows come back ordered by customer id; amounts are integer centavos.
 */
interface ReportQueries
{
    /**
     * Invoiced sales (void invoices left out) per customer and Manila month, for invoices
     * issued in [$from, $to), both UTC instants.
     *
     * @return list<array{customer_id: int, customer_name: string, month: string, invoices: int, amount: int}>
     */
    public function salesByCustomerMonth(CarbonImmutable $from, CarbonImmutable $to): array;

    /**
     * What each customer owes on unpaid, unvoided invoices, by days past due on $asOf
     * (a Manila date): not yet due (0 or less), 1–30, 31–60, 61–90, over 90.
     *
     * @return list<array{customer_id: int, customer_name: string, invoices: int, current: int, days_1_30: int, days_31_60: int, days_61_90: int, over_90: int, total: int}>
     */
    public function arAging(CarbonImmutable $asOf): array;
}
