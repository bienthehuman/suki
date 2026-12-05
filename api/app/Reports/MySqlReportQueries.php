<?php

declare(strict_types=1);

namespace App\Reports;

/** The reports in MySQL and MariaDB SQL: sql/mysql/. */
final class MySqlReportQueries extends SqlFileReportQueries
{
    protected function dialect(): string
    {
        return 'mysql';
    }
}
