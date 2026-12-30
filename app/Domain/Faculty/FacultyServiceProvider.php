<?php

namespace App\Domain\Faculty;

use App\Domain\Faculty\Models\Teacher;
use App\Domain\Faculty\Policies\TeacherPolicy;
use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Support\ServiceProvider;

/**
 * Faculty 域 ServiceProvider：教师档案 + 登录账号联动。
 */
class FacultyServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // 路由由 routes/web.php require 加载（继承 web middleware 组）
        $this->app->make(Gate::class)
            ->policy(Teacher::class, TeacherPolicy::class);
    }
}
