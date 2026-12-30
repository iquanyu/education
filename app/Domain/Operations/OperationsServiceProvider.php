<?php

namespace App\Domain\Operations;

use App\Domain\Operations\Models\OperationLog;
use App\Domain\Operations\Policies\OperationLogPolicy;
use App\Domain\Operations\Services\SettingService;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

/**
 * Operations 域 ServiceProvider：操作日志 + 系统参数 + 待办/健康度/洞察 + 回收站 + 催费。
 *
 * 每请求 boot 把库覆盖参数即时写回 config（老仓同款，无需重启）。
 */
class OperationsServiceProvider extends ServiceProvider
{
    public function boot(SettingService $settings): void
    {
        Gate::policy(OperationLog::class, OperationLogPolicy::class);

        $settings->applyOverrides();
    }
}
