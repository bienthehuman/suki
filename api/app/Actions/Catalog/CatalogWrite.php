<?php

declare(strict_types=1);

namespace App\Actions\Catalog;

use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** A catalog write in a transaction, where losing a race for a unique value is the caller's mistake (422), not a crash. */
final class CatalogWrite
{
    /**
     * @template T
     *
     * @param  Closure(): T  $write
     * @return T
     */
    public static function run(string $field, string $message, Closure $write): mixed
    {
        try {
            return DB::transaction($write, attempts: 3);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([$field => $message]);
        }
    }
}
