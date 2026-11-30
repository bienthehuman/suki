<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Schedule;

Schedule::command('stock:reconcile')->dailyAt('02:00')->timezone('Asia/Manila')->withoutOverlapping();
