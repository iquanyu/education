<?php

use App\Http\Controllers\Admin\Enrollment\EnrollmentController;
use Illuminate\Support\Facades\Route;

// Enrollment 域路由（报名/试听/确认/退班/转班）
Route::middleware(['auth', 'verified'])->prefix('admin')->group(function () {
    Route::get('/classes/{class}/enrollments/candidates', [EnrollmentController::class, 'candidates'])
        ->name('admin.enrollments.candidates');

    Route::post('/classes/{class}/enrollments', [EnrollmentController::class, 'store'])
        ->name('admin.enrollments.store');

    Route::patch('/enrollments/{enrollment}/confirm', [EnrollmentController::class, 'confirm'])
        ->name('admin.enrollments.confirm');

    Route::delete('/enrollments/{enrollment}', [EnrollmentController::class, 'destroy'])
        ->name('admin.enrollments.drop');

    Route::get('/enrollments/transfer-preview', [EnrollmentController::class, 'transferPreview'])
        ->name('admin.enrollments.transfer-preview');

    Route::post('/enrollments/transfer', [EnrollmentController::class, 'transfer'])
        ->name('admin.enrollments.transfer');
});
