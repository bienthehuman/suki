<?php

declare(strict_types=1);

namespace App\Domain\Orders;

use App\Http\Problems\ProblemException;
use App\Http\Problems\ProblemType;

final class InvalidTransition extends ProblemException
{
    public static function problemType(): ProblemType
    {
        return ProblemType::InvalidTransition;
    }
}
