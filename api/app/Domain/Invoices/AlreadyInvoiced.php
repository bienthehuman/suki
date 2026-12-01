<?php

declare(strict_types=1);

namespace App\Domain\Invoices;

use App\Http\Problems\ProblemException;
use App\Http\Problems\ProblemType;

final class AlreadyInvoiced extends ProblemException
{
    public static function problemType(): ProblemType
    {
        return ProblemType::AlreadyInvoiced;
    }
}
