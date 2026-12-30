<?php

namespace App\Domain\Faculty\Policies;

use App\Models\User;

/**
 * 教师档案策略（老仓 TeacherPolicy：admin/staff 专属）。
 */
class TeacherPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->canManageOperations();
    }

    public function view(User $user, object $teacher): bool
    {
        return $user->canManageOperations();
    }

    public function create(User $user): bool
    {
        return $user->canManageOperations();
    }

    public function update(User $user, object $teacher): bool
    {
        return $user->canManageOperations();
    }

    public function delete(User $user, object $teacher): bool
    {
        return $user->canManageOperations();
    }
}
