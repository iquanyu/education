<?php

namespace App\Domain\Student\Policies;

use App\Domain\Enrollment\Data\EnrollmentStatus;
use App\Domain\Enrollment\Models\Enrollment;
use App\Domain\Student\Models\Student;
use App\Models\User;

/**
 * 学员档案策略（老仓 StudentPolicy 语义）。
 *
 * - viewAny：三角色（teacher 可见教学数据）
 * - view：admin/staff 全量；teacher 仅本班在读学员（无教师档案一律 403，fail-closed）
 * - 写操作：admin/staff
 */
class StudentPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->canAccessAdmin();
    }

    public function view(User $user, Student $student): bool
    {
        if ($user->canManageOperations()) {
            return true;
        }

        // 教师只能查看本班在读学员（与 GlobalSearchController/ClassPolicy 同口径）
        $teacherId = $user->teacher?->id;

        if ($teacherId === null) {
            return false;
        }

        return Enrollment::query()
            ->where('student_id', $student->id)
            ->where('status', EnrollmentStatus::Active)
            ->whereIn('course_class_id', fn ($q) => $q->select('id')
                ->from('course_classes')
                ->where('teacher_id', $teacherId))
            ->exists();
    }

    public function create(User $user): bool
    {
        return $user->canManageOperations();
    }

    public function update(User $user, Student $student): bool
    {
        return $user->canManageOperations();
    }

    public function delete(User $user, Student $student): bool
    {
        return $user->canManageOperations();
    }
}
