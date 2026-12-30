<?php

namespace App\Domain\Enrollment\Policies;

use App\Domain\Enrollment\Models\Enrollment;
use App\Models\User;

/**
 * 报名策略。
 *
 * - view：admin/staff 全量；教师仅本班名单（任课教师）
 * - 写操作（enroll/confirm/drop/transfer）：admin/staff（报名是教务职责，教师只读）
 */
class EnrollmentPolicy
{
    public function view(User $user, Enrollment $enrollment): bool
    {
        $teacher = $user->teacher;

        return $user->canAccessAdmin()
            || ($teacher !== null && (int) $enrollment->courseClass->teacher_id === $teacher->id);
    }

    public function enroll(User $user): bool
    {
        return $user->canManageOperations();
    }

    public function confirm(User $user, Enrollment $enrollment): bool
    {
        return $user->canManageOperations();
    }

    public function drop(User $user, Enrollment $enrollment): bool
    {
        return $user->canManageOperations();
    }

    public function transfer(User $user): bool
    {
        return $user->canManageOperations();
    }
}
