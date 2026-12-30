<?php

namespace App\Domain\Catalog;

use App\Domain\Catalog\Models\Course;
use App\Domain\Catalog\Policies\CoursePolicy;
use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Support\ServiceProvider;

/**
 * Catalog 域 ServiceProvider：课程目录。
 */
class CatalogServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // 路由由 routes/web.php require 加载（继承 web middleware 组），域 Provider 只做 policy 注册
        $this->app->make(Gate::class)
            ->policy(Course::class, CoursePolicy::class);
    }
}
