<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Reports\Ranking;
use App\Actions\Reports\SalesByCustomer;
use App\Domain\Money;
use App\Reports\ExecutionPlans;
use App\Reports\ReportQueries;
use App\Reports\SqlFileReportQueries;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('report:sales-by-customer {--plan : Save the query\'s execution plan to app/Reports/plans instead}')]
#[Description('Print invoiced sales per customer over the last 12 Manila months, or save the query\'s execution plan')]
final class ReportSalesByCustomer extends Command
{
    public function handle(ReportQueries $queries, ExecutionPlans $plans): int
    {
        // The report's default range: the last 12 months, this one included.
        $from = CarbonImmutable::now(SalesByCustomer::ZONE)->startOfMonth()->subMonths(11);
        $to = $from->addMonths(12);

        if ($this->option('plan') === true) {
            foreach ($plans->save(fn (SqlFileReportQueries $q) => $q->salesByCustomerMonth($from->utc(), $to->utc())) as $file) {
                $this->components->info('Saved '.str_replace(base_path().'/', '', $file));
            }

            return self::SUCCESS;
        }

        $totals = [];
        foreach ($queries->salesByCustomerMonth($from->utc(), $to->utc()) as $r) {
            $totals[$r['customer_id']] ??= ['customer_id' => $r['customer_id'], 'customer_name' => $r['customer_name'], 'invoices' => 0, 'total' => 0];
            $totals[$r['customer_id']]['invoices'] += $r['invoices'];
            $totals[$r['customer_id']]['total'] += $r['amount'];
        }

        $this->components->info("Sales from {$from->format('Y-m')} to {$to->subMonth()->format('Y-m')}");
        $this->table(['Customer', 'Invoices', 'Total'], array_map(
            fn (array $r): array => [$r['customer_name'], $r['invoices'], Money::centavos($r['total'])->format()],
            Ranking::biggestFirst(array_values($totals)),
        ));

        return self::SUCCESS;
    }
}
