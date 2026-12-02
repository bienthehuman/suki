<?php

declare(strict_types=1);

namespace App\Support\Search;

use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Support\Str;

/** "Contains" search that behaves the same on all four databases, whatever their collation. */
final class Search
{
    /** @param list<literal-string> $columns */
    public static function apply(Builder $query, string $text, array $columns): void
    {
        // [ is a wildcard on SQL Server only; escaping it is harmless elsewhere.
        $like = '%'.preg_replace('/[!%_\[]/', '!$0', Str::lower(trim($text))).'%';

        $query->where(function (Builder $any) use ($columns, $like): void {
            foreach ($columns as $column) {
                $any->orWhereRaw("LOWER({$column}) LIKE ? ESCAPE '!'", [$like]);
            }
        });
    }
}
