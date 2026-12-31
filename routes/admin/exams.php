<?php

use App\Http\Controllers\Admin\Examination\ExamController;
use Illuminate\Support\Facades\Route;

// Examination 域路由（考试 + 成绩录入；档案管理 admin/staff、查看与录入全教学角色）
Route::middleware(['auth', 'verified'])->prefix('admin')->group(function () {
    Route::get('/exams', [ExamController::class, 'index'])
        ->name('admin.exams.index');
    Route::get('/exams/create', [ExamController::class, 'create'])
        ->name('admin.exams.create');
    Route::post('/exams', [ExamController::class, 'store'])
        ->name('admin.exams.store');
    Route::get('/exams/{exam}', [ExamController::class, 'show'])
        ->name('admin.exams.show');
    Route::get('/exams/{exam}/edit', [ExamController::class, 'edit'])
        ->name('admin.exams.edit');
    Route::get('/exams/{exam}/results/create', [ExamController::class, 'createResult'])
        ->name('admin.exams.results.create');
    Route::post('/exams/{exam}/results', [ExamController::class, 'storeResult'])
        ->name('admin.exams.results.store');
    Route::put('/exams/{exam}', [ExamController::class, 'update'])
        ->name('admin.exams.update');
    Route::delete('/exams/{exam}', [ExamController::class, 'destroy'])
        ->name('admin.exams.destroy');
});
