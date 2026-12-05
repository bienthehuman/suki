<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Actions\Imports\ImportProducts;
use App\Domain\Imports\ImportStatus;
use App\Models\ImportRun;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Runs one import on the worker. Tried once: a rerun would start the file again, so an
 * unexpected failure marks the run failed and the admin imports the file again (rows are upserts).
 */
final class RunProductImport implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    /** 10,000 rows take a few minutes. REDIS_QUEUE_RETRY_AFTER must stay above this. */
    public int $timeout = 900;

    public function __construct(public readonly int $runId) {}

    public function handle(ImportProducts $import): void
    {
        $import->handle($this->runId);
    }

    public function failed(?Throwable $e): void
    {
        Log::error('Import failed.', ['run' => $this->runId, 'error' => $e?->getMessage()]);
        ImportRun::query()->whereKey($this->runId)->whereIn('status', [ImportStatus::Pending, ImportStatus::Running])
            ->update(['status' => ImportStatus::Failed, 'error' => 'The import stopped unexpectedly. Rows already imported stay; import the file again to finish.', 'finished_at' => now()]);
    }
}
