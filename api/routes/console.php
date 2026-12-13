<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Schedule;

// Proof of life for the scheduler container's health check (compose.prod.yaml).
Schedule::call(fn () => touch('/tmp/scheduler-heartbeat'))->name('heartbeat')->everyMinute();

Schedule::command('stock:reconcile')->dailyAt('02:00')->timezone('Asia/Manila')->withoutOverlapping();

// Idempotency keys are kept for 7 days (docs/API.md).
Schedule::command('idempotency:prune')->dailyAt('03:00')->timezone('Asia/Manila');

// The low-stock email, before the warehouses open. The worker sends it.
Schedule::command('stock:low-digest')->dailyAt('07:00')->timezone('Asia/Manila');

// Expired device tokens: kept a day for the audit trail's sake, then deleted.
Schedule::command('sanctum:prune-expired --hours=24')->dailyAt('03:15')->timezone('Asia/Manila');
