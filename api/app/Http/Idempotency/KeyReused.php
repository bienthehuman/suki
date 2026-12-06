<?php

declare(strict_types=1);

namespace App\Http\Idempotency;

use App\Http\Problems\ProblemException;
use App\Http\Problems\ProblemType;

/** The same Idempotency-Key with a different request: a client bug, never replayed. */
final class KeyReused extends ProblemException
{
    public static function problemType(): ProblemType
    {
        return ProblemType::IdempotencyKeyReused;
    }
}
