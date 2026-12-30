<?php

namespace App\Domain\Enrollment;

use App\Domain\Enrollment\Models\Enrollment;
use App\Domain\Enrollment\Policies\EnrollmentPolicy;
use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Support\ServiceProvider;

/**
 * Enrollment 域 ServiceProvider：报名/试听/转班/退班。
 */
class EnrollmentServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // 路由由 routes/web.php require 加载（继承 web middleware 组），域 Provider 只做 policy 注册
        $this->app->make(Gate::class)
            ->policy(Enrollment::class, EnrollmentPolicy::class);
    }
}
