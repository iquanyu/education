<?php

namespace App\Domain\Attendance;

use App\Domain\Attendance\Policies\AttendancePolicy;
use App\Domain\Attendance\Services\NullAttendanceCreditSync;
use App\Domain\Attendance\Services\SyncsAttendanceConsumption;
use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Support\ServiceProvider;

/**
 * Attendance 域 ServiceProvider：点名 + 补课 + 考勤历史 + 漏点名。
 */
class AttendanceServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // 课次账同步（Phase 3 先绑 Null；Billing 域 Provider 加载后重绑真实实现）
        $this->app->bind(SyncsAttendanceConsumption::class, NullAttendanceCreditSync::class);
    }

    public function boot(): void
    {
        $gate = $this->app->make(Gate::class);

        // 考勤授权以班级为锚点，但 CourseClass 已绑定 ClassPolicy（Scheduling 域），
        // 模型策略每模型仅一条——这里用命名 ability，不走 Gate::policy 覆盖
        $gate->define('attendance.record', [AttendancePolicy::class, 'record']);
    }
}
