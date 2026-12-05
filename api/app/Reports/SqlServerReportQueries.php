<?php

declare(strict_types=1);

namespace App\Reports;

/** The reports in SQL Server SQL: sql/sqlsrv/. */
final class SqlServerReportQueries extends SqlFileReportQueries
{
    protected function dialect(): string
    {
        return 'sqlsrv';
    }
}
