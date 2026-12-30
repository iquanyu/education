<?php

use App\Http\Controllers\Admin\Attendance\RollCallController;
use Illuminate\Support\Facades\Route;

// Attendance 域路由（点名；日历/漏点名/统计随切片 2/4 加入）
Route::middleware(['auth', 'verified'])->prefix('admin')->group(function () {
    Route::get('/attendance/roll-call', [RollCallController::class, 'create'])
        ->name('admin.attendance.roll-call');
    Route::post('/attendance/roll-call', [RollCallController::class, 'store'])
        ->middleware('throttle:30,1')
        ->name('admin.attendance.roll-call.store');
});
