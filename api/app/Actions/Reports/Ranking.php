<?php

declare(strict_types=1);

namespace App\Actions\Reports;

/**
 * Report rows in one order on every database: by total, largest first, then by name and id.
 * Sorted here, not in SQL, because the four databases collate names differently.
 */
final class Ranking
{
    /**
     * @template T of array{customer_id: int, customer_name: string, total: int}
     *
     * @param  list<T>  $rows
     * @return list<T>
     */
    public static function biggestFirst(array $rows): array
    {
        usort($rows, fn (array $a, array $b): int => [$b['total'], mb_strtolower($a['customer_name']), $a['customer_id']] <=> [$a['total'], mb_strtolower($b['customer_name']), $b['customer_id']]);

        return $rows;
    }
}
