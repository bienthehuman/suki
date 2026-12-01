<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\DeviceTokenController;
use App\Http\Controllers\Api\V1\InvoiceController;
use App\Http\Controllers\Api\V1\MeController;
use App\Http\Controllers\Api\V1\MetaController;
use App\Http\Controllers\Api\V1\OrderController;
use App\Http\Controllers\Api\V1\PickListController;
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
        Route::get('/', [OrderController::class, 'index'])->name('v1.orders.index');
        Route::post('/', [OrderController::class, 'store'])->name('v1.orders.store');
        Route::get('{order}', [OrderController::class, 'show'])->name('v1.orders.show');
        Route::put('{order}/lines', [OrderController::class, 'lines'])->name('v1.orders.lines');
        Route::post('{order}/submit', [OrderController::class, 'submit'])->name('v1.orders.submit');
        Route::post('{order}/approve', [OrderController::class, 'approve'])->name('v1.orders.approve');
        Route::post('{order}/reject', [OrderController::class, 'reject'])->name('v1.orders.reject');
        Route::post('{order}/cancel', [OrderController::class, 'cancel'])->name('v1.orders.cancel');
        Route::post('{order}/pack', [OrderController::class, 'pack'])->name('v1.orders.pack');
        Route::post('{order}/unpack', [OrderController::class, 'unpack'])->name('v1.orders.unpack');
        Route::post('{order}/ship', [OrderController::class, 'ship'])->name('v1.orders.ship');
        Route::post('{order}/invoice', [InvoiceController::class, 'store'])->name('v1.orders.invoice');
    });

    Route::prefix('invoices')->where(['invoice' => '[0-9]{1,18}'])->group(function () {
        Route::get('/', [InvoiceController::class, 'index'])->name('v1.invoices.index');
        Route::get('{invoice}', [InvoiceController::class, 'show'])->name('v1.invoices.show');
        Route::post('{invoice}/mark-paid', [InvoiceController::class, 'markPaid'])->name('v1.invoices.mark-paid');
        Route::post('{invoice}/unmark-paid', [InvoiceController::class, 'unmarkPaid'])->name('v1.invoices.unmark-paid');
        Route::post('{invoice}/void', [InvoiceController::class, 'void'])->name('v1.invoices.void');
    });

    Route::prefix('pick-lists')->where(['list' => '[0-9]{1,18}', 'line' => '[0-9]{1,18}'])->group(function () {
        Route::get('/', [PickListController::class, 'index'])->name('v1.pick-lists.index');
        Route::get('{list}', [PickListController::class, 'show'])->name('v1.pick-lists.show');
        Route::post('{list}/claim', [PickListController::class, 'claim'])->name('v1.pick-lists.claim');
        Route::post('{list}/assign', [PickListController::class, 'assign'])->name('v1.pick-lists.assign');
        Route::post('{list}/lines/{line}/pick', [PickListController::class, 'pick'])->name('v1.pick-lists.pick');
        Route::post('{list}/lines/{line}/unpick', [PickListController::class, 'unpick'])->name('v1.pick-lists.unpick');
    });
});
