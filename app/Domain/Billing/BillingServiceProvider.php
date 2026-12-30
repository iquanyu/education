<?php

namespace App\Domain\Billing;

use App\Domain\Attendance\Services\SyncsAttendanceConsumption;
use App\Domain\Billing\Models\Payment;
use App\Domain\Billing\Policies\PaymentPolicy;
use App\Domain\Billing\Services\AttendanceCreditSync;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

/**
 * Billing 域 ServiceProvider：缴费 + 课次账 + 月缴 + 退费 + 对账 + 报表。
 *
 * Phase 3 预留的考勤→课次账同步接口（SyncsAttendanceConsumption）
 * 在此重绑为真实实现（AttendanceCreditSync）。
 */
class BillingServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Phase 3 预留点收口：考勤扣次/冲正走 CreditLedgerService 复式写入口
        $this->app->bind(SyncsAttendanceConsumption::class, AttendanceCreditSync::class);
    }

    public function boot(): void
    {
        Gate::policy(Payment::class, PaymentPolicy::class);

        // 缴费写入限流（老仓同款：60 次/分钟，防连点之外的第二道保险）
        RateLimiter::for('payments-write', function (Request $request) {
            return Limit::perMinute(60)->by($request->user()?->id ?: $request->ip());
        });
    }
}
