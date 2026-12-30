<?php

use App\Http\Controllers\Admin\Billing\OpeningCreditController;
use App\Http\Controllers\Admin\Billing\OverdueController;
use App\Http\Controllers\Admin\Billing\PaymentController;
use Illuminate\Support\Facades\Route;

// Billing 域路由（缴费 + 补录；月缴/退费/对账/报表随切片 4-7 加入）
Route::middleware(['auth', 'verified'])->prefix('admin')->group(function () {
    Route::get('/billing/payments', [PaymentController::class, 'index'])
        ->name('admin.billing.payments.index');
    Route::get('/billing/payments/create', [PaymentController::class, 'create'])
        ->name('admin.billing.payments.create');
    Route::get('/billing/payments/quote', [PaymentController::class, 'quote'])
        ->name('admin.billing.payments.quote');
    Route::get('/billing/payments/discounts', [PaymentController::class, 'discounts'])
        ->name('admin.billing.payments.discounts');
    Route::post('/billing/payments', [PaymentController::class, 'store'])
        ->middleware('throttle:payments-write')
        ->name('admin.billing.payments.store');
    Route::get('/billing/payments/{payment}', [PaymentController::class, 'show'])
        ->name('admin.billing.payments.show');
    Route::post('/billing/payments/{payment}/refund', [PaymentController::class, 'refund'])
        ->middleware('throttle:payments-write')
        ->name('admin.billing.payments.refund');
    Route::post('/billing/students/{student}/settle/{courseClass}', [PaymentController::class, 'settleStudent'])
        ->middleware('throttle:payments-write')
        ->name('admin.billing.students.settle');

    Route::post('/billing/students/{student}/opening-credit', [OpeningCreditController::class, 'store'])
        ->middleware('throttle:payments-write')
        ->name('admin.billing.students.store-opening-credit');

    Route::get('/billing/overdue', [OverdueController::class, 'index'])
        ->name('admin.billing.overdue.index');
});
