<?php

use App\Http\Controllers\Admin\Operations\OperationLogController;
use App\Http\Controllers\Admin\Operations\StudentHealthController;
use App\Http\Controllers\Admin\Operations\StudentInsightsController;
use App\Http\Controllers\Admin\Operations\SystemSettingController;
use App\Http\Controllers\Admin\Operations\TodoController;
use Illuminate\Support\Facades\Route;

// Operations 域路由（操作日志 + 系统参数中心 + 待办中心 + 健康度/洞察）
Route::middleware(['auth', 'verified'])->prefix('admin')->group(function () {
    Route::get('/todos', [TodoController::class, 'index'])
        ->name('admin.todos.index');

    Route::get('/operation-logs', [OperationLogController::class, 'index'])
        ->name('admin.operation-logs.index');

    Route::get('/student-health', [StudentHealthController::class, 'index'])
        ->name('admin.student-health.index');

    Route::get('/insights', [StudentInsightsController::class, 'index'])
        ->name('admin.insights.index');

    Route::get('/system-settings', [SystemSettingController::class, 'edit'])
        ->name('admin.system-settings.edit');
    Route::put('/system-settings', [SystemSettingController::class, 'update'])
        ->name('admin.system-settings.update');
});
