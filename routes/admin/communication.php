<?php

use App\Http\Controllers\Admin\Communication\NotificationController;
use Illuminate\Support\Facades\Route;

// Communication 域路由（站内通知中心；发送通知限 admin/staff，其余操作本人通知）
Route::middleware(['auth', 'verified'])->prefix('admin')->group(function () {
    Route::get('/notifications', [NotificationController::class, 'index'])
        ->name('admin.notifications.index');
    Route::post('/notifications/read-all', [NotificationController::class, 'markAllAsRead'])
        ->name('admin.notifications.markAllAsRead');
    Route::post('/notifications/bulk-delete', [NotificationController::class, 'bulkDelete'])
        ->name('admin.notifications.bulkDelete');
    Route::get('/notifications/create', [NotificationController::class, 'create'])
        ->name('admin.notifications.create');
    Route::post('/notifications', [NotificationController::class, 'store'])
        ->name('admin.notifications.store');
    // 参数化路由须放在 create 等静态路径之后
    Route::get('/notifications/{notification}', [NotificationController::class, 'show'])
        ->name('admin.notifications.show');
    Route::post('/notifications/{notification}/read', [NotificationController::class, 'markAsRead'])
        ->name('admin.notifications.markAsRead');
    Route::delete('/notifications/{notification}', [NotificationController::class, 'destroy'])
        ->name('admin.notifications.destroy');
});
