<?php

use App\Http\Controllers\Admin\Student\StudentController;
use App\Http\Controllers\Admin\Student\StudentCustomTagController;
use App\Http\Controllers\Admin\Student\StudentFinishController;
use Illuminate\Support\Facades\Route;

// Student 域路由（学员档案 + 学员结课）
Route::middleware(['auth', 'verified'])->prefix('admin')->group(function () {
    Route::resource('students', StudentController::class)
        ->only(['index', 'show', 'store', 'update', 'destroy'])
        ->names('admin.students');

    // 学员自定义标签（VIP/重点/潜力股等运营分组）
    Route::resource('student-tags', StudentCustomTagController::class)
        ->only(['index', 'store', 'update', 'destroy'])
        ->names('admin.student-tags');

    Route::get('/students/{student}/exam-results', [StudentController::class, 'examResults'])
        ->name('admin.students.exam-results');

    Route::get('/students/{student}/finish', [StudentFinishController::class, 'show'])
        ->name('admin.students.finish.show');
    Route::post('/students/{student}/finish', [StudentFinishController::class, 'store'])
        ->name('admin.students.finish.store');
});
