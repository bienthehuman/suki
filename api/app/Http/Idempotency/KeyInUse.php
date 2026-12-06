<?php

declare(strict_types=1);

namespace App\Http\Idempotency;

use App\Http\Problems\ProblemException;
use App\Http\Problems\ProblemType;

/** A request with this key is still running after the wait: retry later, with the same key. */
final class KeyInUse extends ProblemException
{
    public static function problemType(): ProblemType
    {
        return ProblemType::IdempotencyKeyInUse;
    }
}
