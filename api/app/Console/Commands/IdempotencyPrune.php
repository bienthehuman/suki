<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

#[Signature('idempotency:prune')]
#[Description('Forget Idempotency-Keys older than 7 days (scheduled nightly)')]
final class IdempotencyPrune extends Command
{
    public const int KEEP_DAYS = 7;

    public function handle(): int
    {
        $deleted = DB::table('idempotency_keys')->where('created_at', '<', now()->subDays(self::KEEP_DAYS))->delete();
        $this->components->info("Forgot {$deleted} idempotency ".($deleted === 1 ? 'key' : 'keys').'.');

        return self::SUCCESS;
    }
}
