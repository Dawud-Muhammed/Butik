<?php

use App\Http\Controllers\ReportController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'desk'])->group(function () {
    Route::get('/desk/reports', [ReportController::class, 'reports'])->name('desk.reports');
    Route::get('/desk/audit', [ReportController::class, 'audit'])->name('desk.audit');
    Route::get('/desk/reports.csv', [ReportController::class, 'reports'])->name('desk.reports.csv');
    Route::get('/desk/audit.csv', [ReportController::class, 'audit'])->name('desk.audit.csv');
});
