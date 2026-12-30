<?php

use App\Domain\Billing\Services\Installments\InstallmentService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Foundation\Inspiring;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/**
 * 月缴逾期日调度（老仓 payments:sync-installment-overdue）：
 * 过期待付期先按到课结算再标逾期。
 */
Artisan::command('payments:sync-installment-overdue', function (InstallmentService $installments) {
    $count = $installments->syncOverdueStatuses();
    $this->info("已同步月缴逾期状态：{$count} 期。");
})->purpose('Sync overdue status for past-due pending monthly installments')->dailyAt('01:00');
