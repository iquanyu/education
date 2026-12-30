<?php

namespace App\Domain\Access;

use Illuminate\Support\ServiceProvider;

/**
 * Access 域 ServiceProvider（Phase 0 示范域：证明域可自治注册）。
 *
 * 域骨架约定（重构方案 §2.1）：
 * - Models / Policies / Query / Services / Actions / Data
 * - 域内路由：routes/admin/*.php 由本类 boot() 中注册（随域落地逐步启用）
 * - 域间调用只走 Service/Action 公共方法，跨域读走对方 Query（.ai/rules 域间调用规则）
 */
class AccessServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        $this->loadRoutesFrom(domain_route_path('access'));

        Services\RegisterGates::boot($this);
    }
}
