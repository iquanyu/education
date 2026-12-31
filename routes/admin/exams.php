<?php

use App\Http\Controllers\Admin\Examination\ExamController;
use App\Http\Controllers\Admin\Examination\SkillCategoryController;
use App\Http\Controllers\Admin\Examination\SkillItemController;
use Illuminate\Support\Facades\Route;

// Examination 域路由（考试 + 成绩录入 + 知识点；档案管理 admin/staff、查看与录入全教学角色）
Route::middleware(['auth', 'verified'])->prefix('admin')->group(function () {
    Route::get('/exams', [ExamController::class, 'index'])
        ->name('admin.exams.index');
    Route::get('/exams/create', [ExamController::class, 'create'])
        ->name('admin.exams.create');
    Route::post('/exams', [ExamController::class, 'store'])
        ->name('admin.exams.store');
    Route::get('/exams/topic-stats', [ExamController::class, 'topicStats'])
        ->name('admin.exams.topicStats');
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

    // 知识点体系（老仓 exam-skill-items/exam-skill-categories 路由名保持）
    Route::get('/exam-skill-items', [SkillItemController::class, 'index'])
        ->name('admin.exam-skill-items.index');
    Route::post('/exam-skill-items', [SkillItemController::class, 'store'])
        ->name('admin.exam-skill-items.store');
    Route::put('/exam-skill-items/{skill_item}', [SkillItemController::class, 'update'])
        ->name('admin.exam-skill-items.update');
    Route::delete('/exam-skill-items/{skill_item}', [SkillItemController::class, 'destroy'])
        ->name('admin.exam-skill-items.destroy');
    Route::post('/exam-skill-categories', [SkillCategoryController::class, 'store'])
        ->name('admin.exam-skill-categories.store');
    Route::put('/exam-skill-categories/{skill_category}', [SkillCategoryController::class, 'update'])
        ->name('admin.exam-skill-categories.update');
    Route::delete('/exam-skill-categories/{skill_category}', [SkillCategoryController::class, 'destroy'])
        ->name('admin.exam-skill-categories.destroy');
});
