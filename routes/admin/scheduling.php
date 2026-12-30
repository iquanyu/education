<?php

use App\Http\Controllers\Admin\Scheduling\ClassFinishController;
use App\Http\Controllers\Admin\Scheduling\CourseClassController;
use App\Http\Controllers\Admin\Scheduling\SubstitutionController;
use Illuminate\Support\Facades\Route;

// Scheduling 域路由（班级 + 排课 + 停复课 + 代课）
Route::middleware(['auth', 'verified'])->prefix('admin')->group(function () {
    Route::resource('classes', CourseClassController::class)
        ->only(['index', 'show', 'store', 'update', 'destroy'])
        ->names('admin.classes');

    // 停课/复课动作（矩阵 §6-F：status=inactive 的唯一写入口）
    Route::post('/classes/{class}/suspend', [CourseClassController::class, 'suspend'])
        ->name('admin.classes.suspend');
    Route::post('/classes/{class}/resume', [CourseClassController::class, 'resume'])
        ->name('admin.classes.resume');

    // 代课（admin/staff，ClassPolicy::update）
    Route::post('/classes/{class}/substitutions', [SubstitutionController::class, 'store'])
        ->name('admin.classes.substitutions.store');

    // 班级结课（2026-12-30 拍板：单班清算，ClassPolicy::update）
    Route::get('/classes/{class}/finish', [ClassFinishController::class, 'show'])
        ->name('admin.classes.finish.show');
    Route::post('/classes/{class}/finish', [ClassFinishController::class, 'store'])
        ->name('admin.classes.finish.store');
});
