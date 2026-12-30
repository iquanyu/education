<?php

use App\Http\Controllers\Admin\Operations\OperationLogController;
use App\Http\Controllers\Admin\Operations\SystemSettingController;
use Illuminate\Support\Facades\Route;

// Operations 域路由（操作日志 + 系统参数中心；admin/staff）
Route::middleware(['auth', 'verified'])->prefix('admin')->group(function () {
    Route::get('/operation-logs', [OperationLogController::class, 'index'])
        ->name('admin.operation-logs.index');

    Route::get('/system-settings', [SystemSettingController::class, 'edit'])
        ->name('admin.system-settings.edit');
    Route::put('/system-settings', [SystemSettingController::class, 'update'])
        ->name('admin.system-settings.update');
});
