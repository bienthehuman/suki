<?php

declare(strict_types=1);

namespace App\Domain\Imports;

/** A run waits for the worker, runs, then completes (with or without bad rows) or fails as a whole. */
enum ImportStatus: string
{
    case Pending = 'pending';
    case Running = 'running';
    case Completed = 'completed';
    case Failed = 'failed';

    public function finished(): bool
    {
        return $this === self::Completed || $this === self::Failed;
    }
}
