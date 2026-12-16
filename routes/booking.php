<?php

use App\Http\Controllers\VisitController;
use Illuminate\Support\Facades\Route;

foreach (['book' => ['auth'], 'desk/appointments' => ['auth', 'desk']] as $path => $guards) {
    Route::prefix($path)->middleware($guards)->controller(VisitController::class)->group(function () {
        Route::get('/', 'index');
        Route::post('/', 'create')->middleware('throttle:20,1');
        Route::post('/{id}/action', 'change')->whereNumber('id')->middleware('throttle:40,1');
    });
}
Route::middleware(['auth', 'desk'])->group(function () {
    Route::post('/desk/appointments/block', [VisitController::class, 'block']);
    Route::post('/desk/appointments/block/{id}', [VisitController::class, 'unblock'])->whereNumber('id');
});
