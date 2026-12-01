<?php

declare(strict_types=1);

namespace Tests\Concerns;

use Illuminate\Foundation\Testing\RefreshDatabaseState;

/**
 * For tests whose data other processes must see: it is really committed, so the
 * schema is rebuilt before each test and left clean afterwards.
 */
trait CommittedDatabase
{
    protected function setUpCommittedDatabase(): void
    {
        $this->rebuild();
        $this->beforeApplicationDestroyed(fn () => $this->rebuild());
    }

    private function rebuild(): void
    {
        $this->artisan('migrate:fresh', ['--database' => 'owner'])->assertSuccessful();
        RefreshDatabaseState::$migrated = true;
    }
}
