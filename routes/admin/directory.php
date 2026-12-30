<?php

use App\Http\Controllers\Admin\Directory\ClassroomController;
use App\Http\Controllers\Admin\Directory\CommunityController;
use App\Http\Controllers\Admin\Directory\SchoolController;
use Illuminate\Support\Facades\Route;

// Directory 域路由（基础数据：admin/staff）
Route::middleware(['auth', 'verified'])->prefix('admin')->group(function () {
    Route::resource('schools', SchoolController::class)
        ->only(['index', 'store', 'update', 'destroy'])
        ->names('admin.schools');

    Route::resource('communities', CommunityController::class)
        ->only(['index', 'store', 'update', 'destroy'])
        ->names('admin.communities');

    Route::resource('classrooms', ClassroomController::class)
        ->only(['index', 'store', 'update', 'destroy'])
        ->names('admin.classrooms');
});
