<?php

use App\Http\Controllers\Admin\Student\StudentController;
use Illuminate\Support\Facades\Route;

// Student 域路由（学员档案）
Route::middleware(['auth', 'verified'])->prefix('admin')->group(function () {
    Route::resource('students', StudentController::class)
        ->only(['index', 'store', 'update', 'destroy'])
        ->names('admin.students');
});
