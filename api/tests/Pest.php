<?php

declare(strict_types=1);

use Tests\Concerns\CommittedDatabase;
use Tests\Concerns\RefreshDatabaseAsOwner;
use Tests\TestCase;

/*
| Feature tests boot the app and run against a real database (MySQL locally,
| all four dialects in CI): migrations as the owner role, tests as the app role.
| Unit tests are plain PHP with no framework.
*/
pest()->extend(TestCase::class)
    ->use(RefreshDatabaseAsOwner::class)
    ->in('Feature');

/*
| Concurrency tests start real processes, so their data is committed.
*/
pest()->extend(TestCase::class)
    ->use(CommittedDatabase::class)
    ->in('Concurrency');
