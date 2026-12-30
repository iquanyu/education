<?php

use App\Http\Controllers\Admin\Scheduling\CourseClassController;
use Illuminate\Support\Facades\Route;

// Scheduling 域路由（班级 + 排课 + 停复课）
Route::middleware(['auth', 'verified'])->prefix('admin')->group(function () {
    Route::resource('classes', CourseClassController::class)
        ->only(['index', 'show', 'store', 'update', 'destroy'])
        ->names('admin.classes');

    // 停课/复课动作（矩阵 §6-F：status=inactive 的唯一写入口）
    Route::post('/classes/{class}/suspend', [CourseClassController::class, 'suspend'])
        ->name('admin.classes.suspend');
    Route::post('/classes/{class}/resume', [CourseClassController::class, 'resume'])
        ->name('admin.classes.resume');
});
