<?php

use App\Http\Controllers\Admin\Faculty\TeacherController;
use Illuminate\Support\Facades\Route;

// Faculty 域路由（教师档案：admin/staff）
Route::middleware(['auth', 'verified'])->prefix('admin')->group(function () {
    Route::resource('teachers', TeacherController::class)
        ->only(['index', 'show', 'store', 'update', 'destroy'])
        ->names('admin.teachers');
});
