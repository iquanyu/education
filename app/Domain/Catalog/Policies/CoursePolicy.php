<?php

namespace App\Domain\Catalog\Policies;

use App\Domain\Catalog\Models\Course;
use App\Models\User;

/**
 * 课程策略。
 *
 * - viewAny/view：三角色可见（教师需要看课程名排课表）
 * - 写操作（create/update/delete）：admin/staff
 */
class CoursePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->canAccessAdmin();
    }

    public function view(User $user, Course $course): bool
    {
        return $user->canAccessAdmin();
    }

    public function create(User $user): bool
    {
        return $user->canManageOperations();
    }

    public function update(User $user, Course $course): bool
    {
        return $user->canManageOperations();
    }

    public function delete(User $user, Course $course): bool
    {
        return $user->canManageOperations();
    }
}
