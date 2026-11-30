<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Schedule;

// Proof of life for the scheduler container's health check (compose.prod.yaml).
Schedule::call(fn () => touch('/tmp/scheduler-heartbeat'))->name('heartbeat')->everyMinute();

Schedule::command('stock:reconcile')->dailyAt('02:00')->timezone('Asia/Manila')->withoutOverlapping();
