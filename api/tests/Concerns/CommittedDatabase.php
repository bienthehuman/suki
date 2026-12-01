<?php

declare(strict_types=1);

namespace Tests\Concerns;

use Illuminate\Foundation\Testing\RefreshDatabaseState;

/**
 * For tests whose data other processes must see: it is really committed, so the
 * schema is rebuilt after each test. Before one, only if nothing left it clean.
 */
trait CommittedDatabase
{
    protected function setUpCommittedDatabase(): void
    {
        if (! RefreshDatabaseState::$migrated) {
            $this->rebuild();
        }
        $this->beforeApplicationDestroyed(fn () => $this->rebuild());
    }

    private function rebuild(): void
    {
        RefreshDatabaseState::$migrated = false;
        $this->artisan('migrate:fresh', ['--database' => 'owner'])->assertSuccessful();
        RefreshDatabaseState::$migrated = true;
    }
}
