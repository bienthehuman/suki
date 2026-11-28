<?php

declare(strict_types=1);

namespace App\Http\Problems;

use RuntimeException;

/**
 * Base for business-rule failures (InsufficientStock, InvalidTransition, ...).
 * Each subclass names its problem type; the exception handler renders it.
 */
abstract class ProblemException extends RuntimeException
{
    /** @param array<string, mixed> $errors */
    public function __construct(?string $detail = null, public readonly array $errors = [])
    {
        parent::__construct($detail ?? static::problemType()->title());
    }

    abstract public static function problemType(): ProblemType;
}
