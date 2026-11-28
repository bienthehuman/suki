<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\DeviceTokenController;
use App\Http\Controllers\Api\V1\MeController;
use App\Http\Controllers\Api\V1\MetaController;
use App\Http\Controllers\Api\V1\SessionController;
use App\Http\Middleware\EnsureActiveUser;
use Illuminate\Support\Facades\Route;

// Everything here is served under /api/v1 (bootstrap/app.php).
Route::get('/', MetaController::class)->name('v1.meta');

Route::middleware('throttle:login')->group(function () {
    Route::post('auth/login', [SessionController::class, 'store'])->name('v1.auth.login');
    Route::post('auth/tokens', [DeviceTokenController::class, 'store'])->name('v1.auth.tokens.store');
});

Route::middleware(['auth:sanctum', EnsureActiveUser::class])->group(function () {
    Route::get('me', MeController::class)->name('v1.me');
    Route::post('auth/logout', [SessionController::class, 'destroy'])->name('v1.auth.logout');
    Route::delete('auth/tokens/current', [DeviceTokenController::class, 'destroy'])->name('v1.auth.tokens.destroy');
});
