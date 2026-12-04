<?php

declare(strict_types=1);

namespace App\Support\Numbers;

use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Gapless numbers, such as SO-2026-000123: if the transaction rolls back, so does
 * the number. The year is Manila's. Allocate as late as possible, because everyone
 * else waits until this transaction ends, and before any plain read (ReserveStock
 * says why).
 */
final class NextNumber
{
    private const array PREFIX = ['order' => 'SO', 'invoice' => 'INV', 'transfer' => 'TR', 'return' => 'RET'];

    /** @param 'order'|'invoice'|'transfer'|'return' $name */
    public function handle(string $name): string
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('NextNumber runs inside the transaction of the action that calls it.');
        }

        $year = now('Asia/Manila')->format('Y');
        $row = fn (string $period) => DB::table('number_sequences')->where('name', $name)->where('period', $period);

        $row('lock')->lockForUpdate()->sole();
        $next = $row($year)->lockForUpdate()->value('next_value');

        if ($next === null) {
            DB::table('number_sequences')->insert(['name' => $name, 'period' => $year, 'next_value' => 2]);
        } else {
            $row($year)->increment('next_value');
        }

        return sprintf('%s-%s-%06d', self::PREFIX[$name], $year, is_numeric($next) ? (int) $next : 1);
    }
}
