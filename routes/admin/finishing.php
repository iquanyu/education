<?php

use App\Http\Controllers\Admin\Finishing\CourseFinishController;
use Illuminate\Support\Facades\Route;

// Finishing 域路由（课程结课；admin/staff）
Route::middleware(['auth', 'verified'])->prefix('admin')->group(function () {
    Route::get('/courses/{course}/finish', [CourseFinishController::class, 'show'])
        ->name('admin.courses.finish.show');
    Route::post('/courses/{course}/finish', [CourseFinishController::class, 'store'])
        ->name('admin.courses.finish.store');
});
