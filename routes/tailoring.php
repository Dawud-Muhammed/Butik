<?php

use App\Http\Controllers\MaterialsController;
use App\Http\Controllers\TailoringController;
use App\Http\Middleware\GuardCurrency;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->get('/tailoring', [TailoringController::class, 'customer']);
Route::middleware(['auth', 'desk'])->prefix('desk')->group(function () {
    Route::get('tailoring', [TailoringController::class, 'index']);
    Route::post('tailoring', [TailoringController::class, 'store'])->middleware(GuardCurrency::class);
    Route::post('tailoring/capacity', [TailoringController::class, 'capacity']);
    Route::post('tailoring/settings', [TailoringController::class, 'settings']);
    Route::get('tailoring/{id}', [TailoringController::class, 'show'])->whereNumber('id');
    Route::post('tailoring/{id}/{action}', [TailoringController::class, 'modify'])->whereNumber('id')->middleware(GuardCurrency::class);
    Route::get('materials', [MaterialsController::class, 'index']);
    Route::post('materials', [MaterialsController::class, 'receive'])->middleware(GuardCurrency::class);
});
