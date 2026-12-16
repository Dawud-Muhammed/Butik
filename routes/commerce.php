<?php

use App\Http\Controllers\DocumentController;
use App\Http\Controllers\PaymentDeskController;
use App\Http\Controllers\SalesController;
use App\Http\Middleware\GuardCurrency;
use Illuminate\Support\Facades\Route;

Route::get('/track/{order}', [SalesController::class, 'track'])->middleware(['signed', 'throttle:30,1'])->whereNumber('order')->name('order.track');
Route::middleware('auth')->group(function () {
    Route::get('/documents/{id}', DocumentController::class)->whereNumber('id');
    Route::post('/checkout/total', [SalesController::class, 'calculate'])->middleware('throttle:30,1');
    Route::get('/checkout', [SalesController::class, 'checkout']);
    Route::post('/checkout', [SalesController::class, 'create'])->middleware('throttle:20,1')->middleware(GuardCurrency::class);
    Route::middleware('desk')->prefix('desk')->group(function () {
        Route::get('counter', [SalesController::class, 'checkout']);
        Route::post('counter', [SalesController::class, 'create'])->middleware(GuardCurrency::class);
        Route::get('payments', [PaymentDeskController::class, 'accounts']);
        Route::post('payments', [PaymentDeskController::class, 'save'])->middleware(GuardCurrency::class.':exclusive');
        Route::get('shifts', [PaymentDeskController::class, 'shifts']);
        Route::post('shifts', [PaymentDeskController::class, 'shift'])->middleware(GuardCurrency::class);
    });
    foreach (['orders', 'desk/orders'] as $prefix) {
        Route::prefix($prefix)->middleware($prefix === 'orders' ? [] : ['desk'])->group(function () {
            Route::get('/', [SalesController::class, 'index']);
            Route::get('{order}', [SalesController::class, 'show'])->whereNumber('order');
            Route::post('{order}/{action}', [SalesController::class, 'action'])->whereNumber('order')->middleware('throttle:24,1')->middleware(GuardCurrency::class);
            Route::get('{order}/{kind}/{entry}', [SalesController::class, 'evidence'])->whereNumber(['order', 'entry'])->whereIn('kind', ['payment', 'refund', 'reconciliation']);
        });
    }
});
