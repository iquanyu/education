<?php

use App\Http\Controllers\Admin\Scheduling\CourseClassController;
use Illuminate\Support\Facades\Route;

// Scheduling 域路由（班级 + 排课）
Route::middleware(['auth', 'verified'])->prefix('admin')->group(function () {
    Route::resource('classes', CourseClassController::class)
        ->only(['index', 'show', 'store', 'update', 'destroy'])
        ->names('admin.classes');
});
