<?php

use App\Http\Controllers\Admin\Finishing\CourseFinishBalanceController;
use App\Http\Controllers\Admin\Finishing\CourseFinishController;
use Illuminate\Support\Facades\Route;

// Finishing 域路由（课程结课 + 结课余额处置；admin/staff）
Route::middleware(['auth', 'verified'])->prefix('admin')->group(function () {
    Route::get('/courses/{course}/finish', [CourseFinishController::class, 'show'])
        ->name('admin.courses.finish.show');
    Route::post('/courses/{course}/finish', [CourseFinishController::class, 'store'])
        ->name('admin.courses.finish.store');

    Route::get('/courses/{course}/finish-balances', [CourseFinishBalanceController::class, 'index'])
        ->name('admin.courses.finish-balances.index');
    Route::post('/finish-balances/{balance}/transfer', [CourseFinishBalanceController::class, 'transfer'])
        ->name('admin.finish-balances.transfer');
    Route::post('/finish-balances/{balance}/refund', [CourseFinishBalanceController::class, 'refund'])
        ->name('admin.finish-balances.refund');
});
