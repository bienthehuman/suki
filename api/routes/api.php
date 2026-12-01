<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\DeviceTokenController;
use App\Http\Controllers\Api\V1\MeController;
use App\Http\Controllers\Api\V1\MetaController;
use App\Http\Controllers\Api\V1\OrderController;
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

    // At most 18 digits, so every id fits a BIGINT; anything else is a 404.
    Route::prefix('orders')->where(['order' => '[0-9]{1,18}'])->group(function () {
        Route::post('/', [OrderController::class, 'store'])->name('v1.orders.store');
        Route::get('{order}', [OrderController::class, 'show'])->name('v1.orders.show');
        Route::put('{order}/lines', [OrderController::class, 'lines'])->name('v1.orders.lines');
        Route::post('{order}/submit', [OrderController::class, 'submit'])->name('v1.orders.submit');
    });
});
