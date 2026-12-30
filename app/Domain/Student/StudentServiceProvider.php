<?php

namespace App\Domain\Student;

use App\Domain\Student\Models\Student;
use App\Domain\Student\Policies\StudentPolicy;
use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Support\ServiceProvider;

/**
 * Student 域 ServiceProvider：学员档案 + 四标签推导。
 */
class StudentServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // 路由由 routes/web.php require 加载（继承 web middleware 组），域 Provider 只做 policy 注册
        $this->app->make(Gate::class)
            ->policy(Student::class, StudentPolicy::class);
    }
}
