<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Jobs\SendLowStockDigest;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('stock:low-digest')]
#[Description('Queue the low-stock email to admins and warehouse staff (scheduled each morning)')]
final class StockLowDigest extends Command
{
    public function handle(): int
    {
        SendLowStockDigest::dispatch();
        $this->components->info('The low-stock digest is queued.');

        return self::SUCCESS;
    }
}
