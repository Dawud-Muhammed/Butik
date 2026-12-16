<?php

use App\Http\Controllers\DiscoveryController;
use App\Http\Controllers\GuideController;
use Illuminate\Support\Facades\Route;

Route::get('/mark.svg', [GuideController::class, 'mark']);
Route::get('/robots.txt', [GuideController::class, 'robots']);
Route::get('/sitemap.xml', [GuideController::class, 'sitemap']);
Route::get('/collection/{kind}', [GuideController::class, 'collection'])->whereIn('kind', ['suits', 'shoes']);
Route::get('/guides', [GuideController::class, 'article']);
Route::get('/{section}/{slug}', [GuideController::class, 'article'])->whereIn('section', ['guides', 'services', 'branches', 'policies']);
Route::middleware(['auth', 'desk'])->prefix('desk/discovery')->group(function () {
    Route::get('/', [DiscoveryController::class, 'index']);
    Route::post('/', [DiscoveryController::class, 'save']);
    Route::post('/{id}/publish', [DiscoveryController::class, 'publish'])->whereNumber('id');
});
