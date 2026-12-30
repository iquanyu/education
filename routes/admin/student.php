<?php

use App\Http\Controllers\Admin\Student\StudentController;
use App\Http\Controllers\Admin\Student\StudentFinishController;
use Illuminate\Support\Facades\Route;

// Student 域路由（学员档案 + 学员结课）
Route::middleware(['auth', 'verified'])->prefix('admin')->group(function () {
    Route::resource('students', StudentController::class)
        ->only(['index', 'store', 'update', 'destroy'])
        ->names('admin.students');

    Route::get('/students/{student}/finish', [StudentFinishController::class, 'show'])
        ->name('admin.students.finish.show');
    Route::post('/students/{student}/finish', [StudentFinishController::class, 'store'])
        ->name('admin.students.finish.store');
});
