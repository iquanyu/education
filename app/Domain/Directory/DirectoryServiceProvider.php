<?php

namespace App\Domain\Directory;

use App\Domain\Directory\Models\Classroom;
use App\Domain\Directory\Models\Community;
use App\Domain\Directory\Models\School;
use App\Domain\Directory\Policies\DirectoryEntryPolicy;
use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Support\ServiceProvider;

/**
 * Directory 域 ServiceProvider：学校 / 小区 / 教室基础数据。
 */
class DirectoryServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // 路由由 routes/web.php require 加载（继承 web middleware 组：
        // SubstituteBindings/session/CSRF），域 Provider 只做 policy 注册
        $gate = $this->app->make(Gate::class);
        $gate->policy(School::class, DirectoryEntryPolicy::class);
        $gate->policy(Community::class, DirectoryEntryPolicy::class);
        $gate->policy(Classroom::class, DirectoryEntryPolicy::class);
    }
}
