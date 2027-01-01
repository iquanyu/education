<?php

use App\Http\Controllers\Admin\Billing\CashDailyController;
use App\Http\Controllers\Admin\Billing\DiscountRuleController;
use App\Http\Controllers\Admin\Billing\FinancialReportController;
use App\Http\Controllers\Admin\Billing\OpeningCreditController;
use App\Http\Controllers\Admin\Billing\OverdueController;
use App\Http\Controllers\Admin\Billing\PaymentController;
use App\Http\Controllers\Admin\Billing\ReconciliationController;
use App\Http\Controllers\Admin\Billing\StudentDiscountController;
use Illuminate\Support\Facades\Route;

// Billing 域路由（缴费 + 补录 + 月缴/退费 + 对账/日报/报表；切片 8 转班余额预览随接线加入）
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

    // 对账（导入 + 三操作 + 模板下载）
    Route::get('/billing/reconciliations', [ReconciliationController::class, 'index'])
        ->name('admin.billing.reconciliations.index');
    Route::get('/billing/reconciliations/create', [ReconciliationController::class, 'create'])
        ->name('admin.billing.reconciliations.create');
    Route::get('/billing/reconciliations/template', [ReconciliationController::class, 'downloadTemplate'])
        ->name('admin.billing.reconciliations.template');
    Route::post('/billing/reconciliations', [ReconciliationController::class, 'store'])
        ->middleware('throttle:payments-write')
        ->name('admin.billing.reconciliations.store');
    Route::get('/billing/reconciliations/{reconciliation}', [ReconciliationController::class, 'show'])
        ->name('admin.billing.reconciliations.show');
    Route::delete('/billing/reconciliations/{reconciliation}', [ReconciliationController::class, 'destroy'])
        ->middleware('throttle:payments-write')
        ->name('admin.billing.reconciliations.destroy');
    Route::post('/billing/reconciliation-lines/{reconciliationLine}/match', [ReconciliationController::class, 'match'])
        ->middleware('throttle:payments-write')
        ->name('admin.billing.reconciliation-lines.match');
    Route::post('/billing/reconciliation-lines/{reconciliationLine}/ignore', [ReconciliationController::class, 'ignore'])
        ->middleware('throttle:payments-write')
        ->name('admin.billing.reconciliation-lines.ignore');
    Route::post('/billing/reconciliation-lines/{reconciliationLine}/unmatch', [ReconciliationController::class, 'unmatch'])
        ->middleware('throttle:payments-write')
        ->name('admin.billing.reconciliation-lines.unmatch');

    // 收费日报 + 财务报表
    Route::get('/billing/cash-daily', [CashDailyController::class, 'index'])
        ->name('admin.billing.cash-daily.index');
    Route::get('/billing/cash-daily/export', [CashDailyController::class, 'export'])
        ->name('admin.billing.cash-daily.export');
    Route::get('/billing/financial-reports', [FinancialReportController::class, 'index'])
        ->name('admin.billing.financial-reports.index');

    // 优惠管理（规则字典 + 学员个人优惠）
    Route::resource('discount-rules', DiscountRuleController::class)
        ->only(['index', 'store', 'update', 'destroy'])
        ->names('admin.discount-rules');
    Route::resource('student-discounts', StudentDiscountController::class)
        ->only(['index', 'store', 'update', 'destroy'])
        ->names('admin.student-discounts');
});
