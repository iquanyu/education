<?php

use App\Http\Controllers\Admin\Catalog\CourseController;
use Illuminate\Support\Facades\Route;

// Catalog 域路由（课程目录）
Route::middleware(['auth', 'verified'])->prefix('admin')->group(function () {
    Route::resource('courses', CourseController::class)
        ->only(['index', 'show', 'store', 'update', 'destroy'])
        ->names('admin.courses');
});
