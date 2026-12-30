<?php

namespace App\Domain\Operations\Policies;

use App\Models\User;

/**
 * 操作日志/系统参数策略：审计与参数管理限 admin/staff（teacher 不可见）。
 */
class OperationLogPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->canManageOperations();
    }
}
