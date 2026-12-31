<?php

use App\Http\Controllers\Admin\Operations\BatchNotificationController;
use App\Http\Controllers\Admin\Operations\GlobalSearchController;
use App\Http\Controllers\Admin\Operations\OperationLogController;
use App\Http\Controllers\Admin\Operations\PaymentReminderController;
use App\Http\Controllers\Admin\Operations\RecycleBinController;
use App\Http\Controllers\Admin\Operations\StudentHealthController;
use App\Http\Controllers\Admin\Operations\StudentInsightsController;
use App\Http\Controllers\Admin\Operations\SystemSettingController;
use App\Http\Controllers\Admin\Operations\TodoController;
use Illuminate\Support\Facades\Route;

// Operations 域路由（操作日志 + 系统参数中心 + 待办中心 + 健康度/洞察 + 回收站 + 催费 + 批量通知）
Route::middleware(['auth', 'verified'])->prefix('admin')->group(function () {
    Route::get('/todos', [TodoController::class, 'index'])
        ->name('admin.todos.index');

    Route::get('/operation-logs', [OperationLogController::class, 'index'])
        ->name('admin.operation-logs.index');

    Route::get('/student-health', [StudentHealthController::class, 'index'])
        ->name('admin.student-health.index');

    Route::get('/insights', [StudentInsightsController::class, 'index'])
        ->name('admin.insights.index');

    Route::get('/recycle-bin', [RecycleBinController::class, 'index'])
        ->name('admin.recycle-bin.index');
    Route::post('/recycle-bin/restore', [RecycleBinController::class, 'restore'])
        ->name('admin.recycle-bin.restore');

    // 催费提醒（欠费名单行内动作）
    Route::post('/billing/reminders/remind', [PaymentReminderController::class, 'remind'])
        ->name('admin.payment-reminders.remind');
    Route::post('/billing/reminders/extend', [PaymentReminderController::class, 'extend'])
        ->name('admin.payment-reminders.extend');
    Route::get('/billing/reminders/clipboard', [PaymentReminderController::class, 'clipboard'])
        ->name('admin.payment-reminders.clipboard');

    // 批量通知
    Route::post('/batch-notifications', [BatchNotificationController::class, 'store'])
        ->name('admin.batch-notifications.store');

    Route::get('/system-settings', [SystemSettingController::class, 'edit'])
        ->name('admin.system-settings.edit');
    Route::put('/system-settings', [SystemSettingController::class, 'update'])
        ->name('admin.system-settings.update');

    // ⌘K 命令面板实体检索（学员/班级/课程 top 4；teacher 只搜本班学员）
    Route::get('/search', GlobalSearchController::class)
        ->name('admin.search');
});
