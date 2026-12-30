<?php

use App\Http\Controllers\Admin\Attendance\CalendarController;
use App\Http\Controllers\Admin\Attendance\RollCallController;
use Illuminate\Support\Facades\Route;

// Attendance 域路由（点名 + 教学日历；漏点名/统计随切片 4 加入）
Route::middleware(['auth', 'verified'])->prefix('admin')->group(function () {
    Route::get('/attendance', [CalendarController::class, 'index'])
        ->name('admin.attendance.index');
    Route::get('/attendance/day-classes', [CalendarController::class, 'day'])
        ->name('admin.attendance.day-classes');
    Route::get('/attendance/roll-call', [RollCallController::class, 'create'])
        ->name('admin.attendance.roll-call');
    Route::post('/attendance/roll-call', [RollCallController::class, 'store'])
        ->middleware('throttle:30,1')
        ->name('admin.attendance.roll-call.store');
});
