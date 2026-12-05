<?php

declare(strict_types=1);

namespace App\Reports;

use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use UnexpectedValueException;

/** Runs a dialect's SQL files (sql/<dialect>/<report>.sql) on the app connection. */
abstract class SqlFileReportQueries implements ReportQueries
{
    /** @var list<array{report: string, sql: string, bindings: array<string, string>}>|null */
    private ?array $captured = null;

    /** The folder under sql/ that holds this dialect's files. */
    abstract protected function dialect(): string;

    /**
     * Runs $reports and returns each query it ran, with its bindings: what `--plan` explains.
     *
     * @param  Closure(self): mixed  $reports
     * @return list<array{report: string, sql: string, bindings: array<string, string>}>
     */
    public function capture(Closure $reports): array
    {
        $this->captured = [];
        try {
            $reports($this);

            return $this->captured ?? [];
        } finally {
            $this->captured = null;
        }
    }

    public function salesByCustomerMonth(CarbonImmutable $from, CarbonImmutable $to): array
    {
        return array_map(fn (array $r): array => [
            'customer_id' => self::int($r['customer_id']),
            'customer_name' => self::text($r['customer_name']),
            'month' => self::text($r['month']),
            'invoices' => self::int($r['invoices']),
            'amount' => self::int($r['amount']),
        ], $this->run('sales_by_customer_month', ['from' => $from->format('Y-m-d H:i:s'), 'to' => $to->format('Y-m-d H:i:s')]));
    }

    public function arAging(CarbonImmutable $asOf): array
    {
        return array_map(fn (array $r): array => [
            'customer_id' => self::int($r['customer_id']),
            'customer_name' => self::text($r['customer_name']),
            'invoices' => self::int($r['invoices']),
            'current' => self::int($r['current_amount']),
            'days_1_30' => self::int($r['days_1_30']),
            'days_31_60' => self::int($r['days_31_60']),
            'days_61_90' => self::int($r['days_61_90']),
            'over_90' => self::int($r['over_90']),
            'total' => self::int($r['total']),
        ], $this->run('ar_aging', ['as_of' => $asOf->format('Y-m-d')]));
    }

    /** The SQL text of one report in this dialect, for running or explaining. */
    public function sql(string $report): string
    {
        $path = __DIR__."/sql/{$this->dialect()}/{$report}.sql";
        $sql = file_get_contents($path);
        if ($sql === false) {
            throw new RuntimeException("No {$report} report for {$this->dialect()}.");
        }

        return $sql;
    }

    /**
     * @param  array<string, string>  $bindings  named, each used once in the SQL
     * @return list<array<string, mixed>>
     */
    private function run(string $report, array $bindings): array
    {
        if ($this->captured !== null) {
            $this->captured[] = ['report' => $report, 'sql' => $this->sql($report), 'bindings' => $bindings];
        }

        return array_values(array_map(fn (mixed $row): array => (array) $row, DB::select($this->sql($report), $bindings)));
    }

    /** Sums come back as strings on some drivers (MySQL's DECIMAL, PostgreSQL's numeric). */
    private static function int(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : throw new UnexpectedValueException('A report column is not a number.');
    }

    private static function text(mixed $value): string
    {
        return is_string($value) ? $value : throw new UnexpectedValueException('A report column is not text.');
    }
}
