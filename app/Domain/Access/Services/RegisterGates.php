<?php

namespace App\Domain\Access\Services;

use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

/**
 * Access 域能力 Gate 注册（重构方案 §2.5 角色矩阵的接线层）。
 *
 * 约定：ability 命名 `{domain}.{action}`；域 Policy 检查这些 ability，
 * 中央矩阵改动只发生在 AccessControl 一处。
 */
final class RegisterGates
{
    public static function boot(ServiceProvider $provider): void
    {
        Gate::before(function ($user, string $ability) {
            // 无角色账号一律拒绝后台能力（fail-loud：不让默认放行溜过去）
            if ($user instanceof User && ! $user->canAccessAdmin()) {
                return false;
            }

            return null;
        });

        // 教学数据可见：admin/staff/teacher
        Gate::define('teaching.view', fn ($user) => app(AccessControl::class)->canViewTeaching($user));

        // 运营管理（基础数据写、学员档案写、教师档案写）：admin/staff
        Gate::define('operations.manage', fn ($user) => app(AccessControl::class)->canManage($user));

        // PII 全量：admin/staff（其余角色由 DtoRedactor 统一脱敏）
        Gate::define('pii.view-full', fn ($user) => app(AccessControl::class)->canViewFullPii($user));
    }
}
