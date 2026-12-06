<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\AuditLogController;
use App\Http\Controllers\Api\V1\CustomerController;
use App\Http\Controllers\Api\V1\DeviceTokenController;
use App\Http\Controllers\Api\V1\ImportController;
use App\Http\Controllers\Api\V1\InvoiceController;
use App\Http\Controllers\Api\V1\MeController;
use App\Http\Controllers\Api\V1\MetaController;
use App\Http\Controllers\Api\V1\OrderController;
use App\Http\Controllers\Api\V1\PickListController;
use App\Http\Controllers\Api\V1\PriceListController;
use App\Http\Controllers\Api\V1\ProductController;
use App\Http\Controllers\Api\V1\ReportController;
use App\Http\Controllers\Api\V1\ReturnController;
use App\Http\Controllers\Api\V1\SessionController;
use App\Http\Controllers\Api\V1\StockController;
use App\Http\Controllers\Api\V1\TransferController;
use App\Http\Controllers\Api\V1\UserController;
use App\Http\Controllers\Api\V1\WarehouseController;
use App\Http\Middleware\EnsureActiveUser;
use App\Http\Middleware\Idempotent;
use Illuminate\Support\Facades\Route;

// Everything here is served under /api/v1 (bootstrap/app.php).
Route::get('/', MetaController::class)->name('v1.meta');

Route::middleware('throttle:login')->group(function () {
    Route::post('auth/login', [SessionController::class, 'store'])->name('v1.auth.login');
    Route::post('auth/tokens', [DeviceTokenController::class, 'store'])->name('v1.auth.tokens.store');
});

// Opened from a signed, expiring link (GET invoices/{id}/pdf), so no login: the signature is the permission.
Route::get('invoices/{invoice}/pdf/file', [InvoiceController::class, 'pdfFile'])
    ->middleware(['signed:relative', 'throttle:30,1'])->where('invoice', '[0-9]{1,18}')->name('v1.invoices.pdf.file');

Route::middleware(['auth:sanctum', EnsureActiveUser::class])->group(function () {
    Route::get('me', MeController::class)->name('v1.me');
    Route::post('auth/logout', [SessionController::class, 'destroy'])->name('v1.auth.logout');
    Route::delete('auth/tokens/current', [DeviceTokenController::class, 'destroy'])->name('v1.auth.tokens.destroy');

    // At most 18 digits, so every id fits a BIGINT; anything else is a 404.
    Route::prefix('orders')->where(['order' => '[0-9]{1,18}'])->group(function () {
        Route::get('/', [OrderController::class, 'index'])->name('v1.orders.index');
        Route::post('/', [OrderController::class, 'store'])->name('v1.orders.store');
        Route::get('{order}', [OrderController::class, 'show'])->name('v1.orders.show');
        Route::get('{order}/history', [OrderController::class, 'history'])->name('v1.orders.history');
        Route::put('{order}/lines', [OrderController::class, 'lines'])->name('v1.orders.lines');
        Route::put('{order}/warehouse', [OrderController::class, 'warehouse'])->name('v1.orders.warehouse');
        Route::post('{order}/submit', [OrderController::class, 'submit'])->name('v1.orders.submit');
        Route::post('{order}/approve', [OrderController::class, 'approve'])->name('v1.orders.approve');
        Route::post('{order}/reject', [OrderController::class, 'reject'])->name('v1.orders.reject');
        Route::post('{order}/cancel', [OrderController::class, 'cancel'])->name('v1.orders.cancel');
        Route::post('{order}/pack', [OrderController::class, 'pack'])->name('v1.orders.pack')->middleware(Idempotent::class);
        Route::post('{order}/unpack', [OrderController::class, 'unpack'])->name('v1.orders.unpack')->middleware(Idempotent::class);
        Route::post('{order}/ship', [OrderController::class, 'ship'])->name('v1.orders.ship')->middleware(Idempotent::class);
        Route::post('{order}/invoice', [InvoiceController::class, 'store'])->name('v1.orders.invoice');
        Route::post('{order}/returns', [ReturnController::class, 'store'])->name('v1.orders.returns.store')->middleware(Idempotent::class);
    });

    Route::prefix('invoices')->where(['invoice' => '[0-9]{1,18}'])->group(function () {
        Route::get('/', [InvoiceController::class, 'index'])->name('v1.invoices.index');
        Route::get('{invoice}', [InvoiceController::class, 'show'])->name('v1.invoices.show');
        Route::get('{invoice}/pdf', [InvoiceController::class, 'pdfLink'])->name('v1.invoices.pdf');
        Route::post('{invoice}/mark-paid', [InvoiceController::class, 'markPaid'])->name('v1.invoices.mark-paid');
        Route::post('{invoice}/unmark-paid', [InvoiceController::class, 'unmarkPaid'])->name('v1.invoices.unmark-paid');
        Route::post('{invoice}/void', [InvoiceController::class, 'void'])->name('v1.invoices.void');
    });

    Route::prefix('returns')->where(['orderReturn' => '[0-9]{1,18}'])->group(function () {
        Route::get('/', [ReturnController::class, 'index'])->name('v1.returns.index');
        Route::get('returnable', [ReturnController::class, 'returnable'])->name('v1.returns.returnable');
        Route::get('{orderReturn}', [ReturnController::class, 'show'])->name('v1.returns.show');
        Route::post('{orderReturn}/approve', [ReturnController::class, 'approve'])->name('v1.returns.approve');
        Route::post('{orderReturn}/reject', [ReturnController::class, 'reject'])->name('v1.returns.reject');
    });

    Route::prefix('pick-lists')->where(['list' => '[0-9]{1,18}', 'line' => '[0-9]{1,18}'])->group(function () {
        Route::get('/', [PickListController::class, 'index'])->name('v1.pick-lists.index');
        Route::get('{list}', [PickListController::class, 'show'])->name('v1.pick-lists.show');
        Route::post('{list}/claim', [PickListController::class, 'claim'])->name('v1.pick-lists.claim')->middleware(Idempotent::class);
        Route::get('{list}/pickers', [PickListController::class, 'pickers'])->name('v1.pick-lists.pickers');
        Route::post('{list}/assign', [PickListController::class, 'assign'])->name('v1.pick-lists.assign');
        Route::post('{list}/lines/{line}/pick', [PickListController::class, 'pick'])->name('v1.pick-lists.pick')->middleware(Idempotent::class);
        Route::post('{list}/lines/{line}/unpick', [PickListController::class, 'unpick'])->name('v1.pick-lists.unpick')->middleware(Idempotent::class);
    });

    Route::get('me/credit', [CustomerController::class, 'credit'])->name('v1.me.credit');

    Route::get('audit-logs', [AuditLogController::class, 'index'])->name('v1.audit-logs.index');

    Route::prefix('customers')->where(['customer' => '[0-9]{1,18}'])->group(function () {
        Route::get('/', [CustomerController::class, 'index'])->name('v1.customers.index');
        Route::post('/', [CustomerController::class, 'store'])->name('v1.customers.store');
        Route::get('{customer}', [CustomerController::class, 'show'])->name('v1.customers.show');
        Route::put('{customer}', [CustomerController::class, 'update'])->name('v1.customers.update');
        Route::post('{customer}/hold', [CustomerController::class, 'hold'])->name('v1.customers.hold');
        Route::post('{customer}/release-hold', [CustomerController::class, 'releaseHold'])->name('v1.customers.release-hold');
    });

    Route::prefix('products')->where(['product' => '[0-9]{1,18}', 'code' => '[^/]{1,50}'])->group(function () {
        Route::get('/', [ProductController::class, 'index'])->name('v1.products.index');
        Route::get('by-barcode/{code}', [ProductController::class, 'byBarcode'])->name('v1.products.by-barcode');
        Route::post('/', [ProductController::class, 'store'])->name('v1.products.store');
        Route::put('{product}', [ProductController::class, 'update'])->name('v1.products.update');
    });

    Route::prefix('reports')->group(function () {
        Route::get('sales-by-customer', [ReportController::class, 'sales'])->name('v1.reports.sales-by-customer');
        Route::get('ar-aging', [ReportController::class, 'arAging'])->name('v1.reports.ar-aging');
        Route::get('low-stock', [ReportController::class, 'lowStock'])->name('v1.reports.low-stock');
        Route::get('stale-pending', [ReportController::class, 'stalePending'])->name('v1.reports.stale-pending');
    });

    Route::prefix('imports')->where(['importRun' => '[0-9]{1,18}'])->group(function () {
        Route::get('/', [ImportController::class, 'index'])->name('v1.imports.index');
        Route::post('products', [ImportController::class, 'storeProducts'])->name('v1.imports.products');
        Route::get('{importRun}', [ImportController::class, 'show'])->name('v1.imports.show');
        Route::get('{importRun}/errors', [ImportController::class, 'errors'])->name('v1.imports.errors');
    });

    Route::prefix('price-lists')->where(['priceList' => '[0-9]{1,18}', 'item' => '[0-9]{1,18}'])->group(function () {
        Route::get('/', [PriceListController::class, 'index'])->name('v1.price-lists.index');
        Route::post('/', [PriceListController::class, 'store'])->name('v1.price-lists.store');
        Route::put('{priceList}', [PriceListController::class, 'update'])->name('v1.price-lists.update');
        Route::get('{priceList}/items', [PriceListController::class, 'items'])->name('v1.price-lists.items.index');
        Route::post('{priceList}/items', [PriceListController::class, 'addItem'])->name('v1.price-lists.items.store');
        Route::put('{priceList}/items/{item}', [PriceListController::class, 'updateItem'])->name('v1.price-lists.items.update');
        Route::delete('{priceList}/items/{item}', [PriceListController::class, 'removeItem'])->name('v1.price-lists.items.destroy');
    });

    Route::prefix('warehouses')->where(['warehouse' => '[0-9]{1,18}'])->group(function () {
        Route::get('/', [WarehouseController::class, 'index'])->name('v1.warehouses.index');
        Route::post('/', [WarehouseController::class, 'store'])->name('v1.warehouses.store');
        Route::put('{warehouse}', [WarehouseController::class, 'update'])->name('v1.warehouses.update');
    });

    Route::prefix('users')->where(['user' => '[0-9]{1,18}'])->group(function () {
        Route::get('/', [UserController::class, 'index'])->name('v1.users.index');
        Route::post('/', [UserController::class, 'store'])->name('v1.users.store');
        Route::put('{user}', [UserController::class, 'update'])->name('v1.users.update');
    });

    Route::prefix('transfers')->where(['transfer' => '[0-9]{1,18}'])->group(function () {
        Route::get('/', [TransferController::class, 'index'])->name('v1.transfers.index');
        Route::post('/', [TransferController::class, 'store'])->name('v1.transfers.store');
        Route::get('{transfer}', [TransferController::class, 'show'])->name('v1.transfers.show');
        Route::post('{transfer}/ship', [TransferController::class, 'ship'])->name('v1.transfers.ship')->middleware(Idempotent::class);
        Route::post('{transfer}/receive', [TransferController::class, 'receive'])->name('v1.transfers.receive')->middleware(Idempotent::class);
        Route::post('{transfer}/cancel', [TransferController::class, 'cancel'])->name('v1.transfers.cancel');
    });

    Route::get('stock-levels', [StockController::class, 'levels'])->name('v1.stock-levels.index');
    Route::get('stock-movements', [StockController::class, 'movements'])->name('v1.stock-movements.index');
    Route::post('stock-movements/{movement}/reverse', [StockController::class, 'reverse'])->where('movement', '[0-9]{1,18}')->name('v1.stock-movements.reverse');
    Route::post('stock-receipts', [StockController::class, 'receive'])->name('v1.stock-receipts.store')->middleware(Idempotent::class);
    Route::post('stock-counts', [StockController::class, 'count'])->name('v1.stock-counts.store')->middleware(Idempotent::class);
    Route::post('stock-adjustments', [StockController::class, 'adjust'])->name('v1.stock-adjustments.store');
});
