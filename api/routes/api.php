<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\MetaController;
use Illuminate\Support\Facades\Route;

// Everything here is served under /api/v1 (bootstrap/app.php).
Route::get('/', MetaController::class)->name('v1.meta');
