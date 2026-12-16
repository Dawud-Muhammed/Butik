<?php

use App\Http\Controllers\AdministrationController;
use App\Http\Controllers\IdentityController;
use App\Http\Controllers\TeamController;
use App\Http\Middleware\GuardCurrency;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    foreach (['/login' => 'login', '/staff/login' => 'staff.login', '/register' => 'register',
        '/forgot-password' => 'password.request', '/reset-password/{token}' => 'password.reset', '/two-factor' => 'otp'] as $url => $name) {
        Route::get($url, [IdentityController::class, 'form'])->name($name);
    }
    foreach (['/login' => 'login', '/staff/login' => 'login', '/register' => 'register',
        '/forgot-password' => 'forgot', '/reset-password' => 'reset', '/two-factor' => 'otp'] as $url => $action) {
        Route::post($url, [IdentityController::class, $action])->middleware('throttle:15,1');
    }
    Route::get('/invite/{token}', [TeamController::class, 'showInvite'])->middleware('throttle:20,1');
    Route::post('/invite/{token}', [TeamController::class, 'activate'])->middleware('throttle:8,1');
});
Route::middleware('auth')->group(function () {
    Route::post('/logout', [IdentityController::class, 'logout'])->name('logout');
    Route::match(['GET', 'POST'], '/profile', [IdentityController::class, 'profile'])->middleware('throttle:30,1');
});
Route::middleware(['auth', 'desk'])->prefix('desk')->group(function () {
    Route::get('/team', [TeamController::class, 'index']);
    Route::post('/team/invite', [TeamController::class, 'invite'])->middleware('throttle:30,1');
    Route::post('/team/invitations/{id}/{action}', [TeamController::class, 'reviseInvitation'])->whereIn('action', ['cancel', 'resend'])->middleware('throttle:30,1');
    Route::post('/team/jobs/{id}/measurer', [TeamController::class, 'reassign'])->whereNumber('id');
    Route::post('/team/{id}/access', [TeamController::class, 'assign']);
    Route::post('/team/{id}/{action}', [TeamController::class, 'account'])->whereIn('action', ['suspend', 'reactivate', 'revoke']);
    Route::get('/roles', [AdministrationController::class, 'roles']);
    Route::post('/roles', [AdministrationController::class, 'saveRole']);
    Route::post('/roles/{id}/archive', [AdministrationController::class, 'archive']);
    Route::get('/branches', [AdministrationController::class, 'branches']);
    Route::post('/branches', [AdministrationController::class, 'saveBranch'])->middleware(GuardCurrency::class.':exclusive');
});
