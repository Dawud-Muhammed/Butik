<?php

use App\Http\Controllers\BrandController;
use App\Http\Controllers\SetupController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'desk'])->prefix('desk')->group(function () {
    Route::get('/setup', [SetupController::class, 'show']);
    Route::post('/setup', [SetupController::class, 'advance'])->middleware('throttle:30,1');
    Route::get('/settings/media/{name}', [BrandController::class, 'media'])->where('name', '[a-zA-Z0-9]+\.[a-zA-Z]+');
});
