<?php

namespace App\Domain\Billing;

use Illuminate\Support\ServiceProvider;

/**
 * Billing 域 ServiceProvider：缴费 + 课次账 + 月缴 + 退费 + 对账 + 报表。
 *
 * Phase 3 预留的考勤→课次账同步接口（SyncsAttendanceConsumption）
 * 在切片 6 重绑为真实实现（AttendanceCreditSync），此前保持 Null。
 */
class BillingServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        //
    }
}
