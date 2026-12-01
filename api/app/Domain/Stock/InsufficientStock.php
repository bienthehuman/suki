<?php

declare(strict_types=1);

namespace App\Domain\Stock;

use App\Http\Problems\ProblemException;
use App\Http\Problems\ProblemType;

final class InsufficientStock extends ProblemException
{
    public static function problemType(): ProblemType
    {
        return ProblemType::InsufficientStock;
    }
}
