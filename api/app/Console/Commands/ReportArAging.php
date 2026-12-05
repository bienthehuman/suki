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

#[Signature('report:ar-aging {--plan : Save the query\'s execution plan to app/Reports/plans instead}')]
#[Description('Print what each customer owes today, by days past due, or save its execution plan')]
final class ReportArAging extends Command
{
    public function handle(ReportQueries $queries, ExecutionPlans $plans): int
    {
        $asOf = CarbonImmutable::now(SalesByCustomer::ZONE)->startOfDay();

        if ($this->option('plan') === true) {
            foreach ($plans->save(fn (SqlFileReportQueries $q) => $q->arAging($asOf)) as $file) {
                $this->components->info('Saved '.str_replace(base_path().'/', '', $file));
            }

            return self::SUCCESS;
        }

        $peso = fn (int $centavos): string => Money::centavos($centavos)->format();
        $this->components->info("Receivables as of {$asOf->format('Y-m-d')}");
        $this->table(
            ['Customer', 'Invoices', 'Not yet due', '1–30', '31–60', '61–90', 'Over 90', 'Total'],
            array_map(fn (array $r): array => [
                $r['customer_name'], $r['invoices'], $peso($r['current']), $peso($r['days_1_30']), $peso($r['days_31_60']),
                $peso($r['days_61_90']), $peso($r['over_90']), $peso($r['total']),
            ], Ranking::biggestFirst($queries->arAging($asOf))),
        );

        return self::SUCCESS;
    }
}
