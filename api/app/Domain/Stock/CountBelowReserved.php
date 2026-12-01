<?php

declare(strict_types=1);

namespace App\Domain\Stock;

use App\Http\Problems\ProblemException;
use App\Http\Problems\ProblemType;

final class CountBelowReserved extends ProblemException
{
    public static function problemType(): ProblemType
    {
        return ProblemType::CountBelowReserved;
    }
}
