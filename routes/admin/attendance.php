<?php

use App\Http\Controllers\Admin\Attendance\CalendarController;
use App\Http\Controllers\Admin\Attendance\MakeupController;
use App\Http\Controllers\Admin\Attendance\ReportController;
use App\Http\Controllers\Admin\Attendance\RollCallController;
use Illuminate\Support\Facades\Route;

// Attendance 域路由（点名 + 教学日历 + 补课 + 漏点名/统计/导出）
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

    // 补课（只能同日跨班、同课程）
    Route::get('/attendance/available-makeup-classes', [MakeupController::class, 'available'])
        ->name('admin.attendance.makeup.available');
    Route::post('/attendance/makeup', [MakeupController::class, 'store'])
        ->name('admin.attendance.makeup.store');
    Route::post('/attendance/makeup/{makeup}/complete', [MakeupController::class, 'complete'])
        ->name('admin.attendance.makeup.complete');
    Route::post('/attendance/makeup/{makeup}/cancel', [MakeupController::class, 'cancel'])
        ->name('admin.attendance.makeup.cancel');

    // 漏点名 / 统计 / 导出
    Route::get('/attendance/gaps', [ReportController::class, 'gaps'])
        ->name('admin.attendance.gaps');
    Route::get('/attendance/gaps/export', [ReportController::class, 'exportGaps'])
        ->name('admin.attendance.gaps.export');
    Route::get('/attendance/statistics', [ReportController::class, 'statistics'])
        ->name('admin.attendance.statistics');
    Route::get('/attendance/statistics/export', [ReportController::class, 'exportStatistics'])
        ->name('admin.attendance.statistics.export');
});
