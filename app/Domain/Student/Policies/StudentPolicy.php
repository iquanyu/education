<?php

namespace App\Domain\Student\Policies;

use App\Models\User;

/**
 * 学员档案策略（老仓 StudentPolicy 语义）。
 *
 * - viewAny/view：三角色（teacher 可见教学数据）
 * - 写操作：admin/staff
 * - teacher 范围收窄（只读本班学员）Phase 2 班级落地后接线
 */
class StudentPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->canAccessAdmin();
    }

    public function view(User $user, object $student): bool
    {
        return $user->canAccessAdmin();
    }

    public function create(User $user): bool
    {
        return $user->canManageOperations();
    }

    public function update(User $user, object $student): bool
    {
        return $user->canManageOperations();
    }

    public function delete(User $user, object $student): bool
    {
        return $user->canManageOperations();
    }
}
