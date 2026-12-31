<?php

namespace App\Domain\Examination\Policies;

use App\Models\User;

/**
 * 考试知识点策略：查看 = 全教学角色；分类/条目管理（建/改/删）= admin/staff。
 * 条目与分类共用（Item/Category 两模型注册到同一策略）。
 */
class ExamSkillItemPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->canAccessAdmin();
    }

    public function view(User $user, mixed $model): bool
    {
        return $user->canAccessAdmin();
    }

    public function create(User $user): bool
    {
        return $user->canManageOperations();
    }

    public function update(User $user, mixed $model): bool
    {
        return $user->canManageOperations();
    }

    public function delete(User $user, mixed $model): bool
    {
        return $user->canManageOperations();
    }
}
