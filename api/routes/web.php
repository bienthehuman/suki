<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

// API-only app: the web client lives in /web. The API reference moves here in slice 0.4.
Route::get('/', fn () => response()->json(['name' => config('app.name'), 'health' => url('/up')]));
