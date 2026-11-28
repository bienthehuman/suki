<?php

declare(strict_types=1);

use App\Http\Problems\ProblemType;
use Illuminate\Support\Facades\Route;

// API-only app: the web client lives in /web. The API reference is at /docs/api (Scramble).
Route::redirect('/', '/docs/api');

// Problem `type` URIs resolve to a short description of that error.
Route::get('/problems/{type}', fn (ProblemType $type) => response()->json([
    'type' => $type->uri(),
    'title' => $type->title(),
    'status' => $type->status(),
]))->name('problems.show');
