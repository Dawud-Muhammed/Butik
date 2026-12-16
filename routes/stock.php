<?php

use App\Http\Controllers\CatalogController;
use App\Http\Controllers\StockController;
use App\Http\Middleware\GuardCurrency;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'desk'])->prefix('desk')->group(function () {
    Route::get('products', [CatalogController::class, 'index']);
    Route::post('products/save', [CatalogController::class, 'save'])->middleware(GuardCurrency::class);
    Route::post('products/term', [CatalogController::class, 'term']);
    Route::post('products/look', [CatalogController::class, 'look']);
    Route::get('products/{product}/media/{name}', [CatalogController::class, 'preview'])
        ->whereNumber('product')->where('name', '[a-zA-Z0-9]+\.(?:jpg|jpeg|png|webp)');
    Route::post('products/{product}/media', [CatalogController::class, 'media'])->whereNumber('product');
    Route::post('products/{product}/state', [CatalogController::class, 'state'])->whereNumber('product');
    Route::get('stock', [StockController::class, 'index']);
    Route::post('stock', [StockController::class, 'mutate'])->middleware(GuardCurrency::class);
});
