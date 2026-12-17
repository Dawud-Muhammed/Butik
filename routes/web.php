<?php

use App\Http\Controllers\BoutiqueController;
use App\Http\Controllers\BrandController;
use App\Http\Controllers\TestMailController;
use App\Http\Controllers\WorkspaceController;
use Illuminate\Support\Facades\Route;

Route::post('/desk/settings/test-email', TestMailController::class)
    ->middleware(['auth', 'desk', 'throttle:1,1,test-mail-']);

Route::get('/', [BoutiqueController::class, 'store'])->name('home');
Route::get('/collection', [BoutiqueController::class, 'store']);
Route::get('/piece/{slug}', [BoutiqueController::class, 'store']);
Route::get('/bag', [BoutiqueController::class, 'store']);
Route::get('/visit', [BoutiqueController::class, 'store']);
Route::get('/wishlist', [BoutiqueController::class, 'store']);
Route::post('/wishlist/{product}', [BoutiqueController::class, 'save'])->whereNumber('product')->middleware('throttle:90,1');
Route::post('/bag/check', [BoutiqueController::class, 'check'])->middleware('throttle:90,1');
Route::middleware('auth')->group(function () {
    Route::get('/account', [WorkspaceController::class, 'account']);
    Route::get('/inbox', [WorkspaceController::class, 'inbox']);
    Route::post('/inbox/read', [WorkspaceController::class, 'read']);
    Route::middleware('desk')->prefix('desk')->group(function () {
        Route::get('/', [WorkspaceController::class, 'overview']);
        Route::post('/switch', [WorkspaceController::class, 'selectBranch']);
        Route::get('/settings', [BrandController::class, 'index']);
        Route::post('/settings', [BrandController::class, 'save']);
        Route::post('/settings/{id}/publish', [BrandController::class, 'publish'])->whereNumber('id');
        Route::get('/customers', [WorkspaceController::class, 'customers']);
        Route::post('/customers/{id}/contact', [WorkspaceController::class, 'contact'])->whereNumber('id');
    });
});
require __DIR__.'/identity.php';
require __DIR__.'/stock.php';
require __DIR__.'/commerce.php';
require __DIR__.'/booking.php';
require __DIR__.'/tailoring.php';
require __DIR__.'/reports.php';
require __DIR__.'/discovery.php';
require __DIR__.'/settings.php';

// Pass unknown GETs through the web session so the safe error page can restore this viewer's theme.
Route::fallback(static fn () => abort(404));
