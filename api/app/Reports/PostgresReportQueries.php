<?php

declare(strict_types=1);

namespace App\Reports;

/** The reports in PostgreSQL SQL: sql/pgsql/. */
final class PostgresReportQueries extends SqlFileReportQueries
{
    protected function dialect(): string
    {
        return 'pgsql';
    }
}
