<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Support\Stock\StockReconciler;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

#[Signature('stock:reconcile')]
#[Description('Report stock that disagrees with the ledger or with open orders. Changes nothing')]
final class StockReconcile extends Command
{
    public function handle(StockReconciler $reconciler): int
    {
        $drift = $reconciler->drift();

        if ($drift === []) {
            $this->components->info('Stock agrees with the ledger and open orders.');

            return self::SUCCESS;
        }

        Log::critical('Stock drift found.', ['drift' => $drift]);
        $this->table(['Product', 'Warehouse', 'Problem', 'Stored', 'Expected'], $drift);

        return self::FAILURE;
    }
}
