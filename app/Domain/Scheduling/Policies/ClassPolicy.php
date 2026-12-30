<?php

namespace App\Domain\Scheduling\Policies;

use App\Domain\Scheduling\Models\CourseClass;
use App\Models\User;

/**
 * 班级策略。
 *
 * - viewAny/view：三角色（教师要看自己班级）
 * - 写操作：admin/staff（排课是教务职责）
 */
class ClassPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->canAccessAdmin();
    }

    public function view(User $user, CourseClass $class): bool
    {
        if ($user->canManageOperations()) {
            return true;
        }

        // 教师只能查看自己任教的班级（无任教班级则一律 403）
        $teacher = $user->teacher;

        return $teacher !== null && $class->teacher_id === $teacher->id;
    }

    public function create(User $user): bool
    {
        return $user->canManageOperations();
    }

    public function update(User $user, CourseClass $class): bool
    {
        return $user->canManageOperations();
    }

    public function delete(User $user, CourseClass $class): bool
    {
        return $user->canManageOperations();
    }
}
