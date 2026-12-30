<?php

namespace App\Domain\Scheduling;

use App\Domain\Scheduling\Models\CourseClass;
use App\Domain\Scheduling\Policies\ClassPolicy;
use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Support\ServiceProvider;

/**
 * Scheduling 域 ServiceProvider：班级 + 排课 + 冲突校验。
 */
class SchedulingServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // 路由由 routes/web.php require 加载（继承 web middleware 组），域 Provider 只做 policy 注册
        $this->app->make(Gate::class)
            ->policy(CourseClass::class, ClassPolicy::class);
    }
}
