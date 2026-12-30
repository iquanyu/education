<?php

namespace App\Domain\Directory\Policies;

use App\Models\User;

/**
 * Directory 三档案统一策略（老仓 SchoolPolicy/CommunityPolicy/ClassroomPolicy 同构合并）。
 *
 * 矩阵（重构方案 §2.5）：
 * - viewAny/view：admin/staff（基础数据教师不可见）
 * - 写操作：admin/staff
 */
class DirectoryEntryPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->canManageOperations();
    }

    public function view(User $user, object $entry): bool
    {
        return $user->canManageOperations();
    }

    public function create(User $user): bool
    {
        return $user->canManageOperations();
    }

    public function update(User $user, object $entry): bool
    {
        return $user->canManageOperations();
    }

    public function delete(User $user, object $entry): bool
    {
        return $user->canManageOperations();
    }
}
