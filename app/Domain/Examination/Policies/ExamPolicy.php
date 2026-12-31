<?php

namespace App\Domain\Examination\Policies;

use App\Domain\Examination\Models\Exam;
use App\Domain\Scheduling\Models\CourseClass;
use App\Models\User;

/**
 * 考试策略：查看与录成绩 = 全教学角色（admin/staff/teacher）；
 * 考试档案管理（建/改/删）= admin/staff。
 *
 * 教师越权修复（重构方案 P1-3）：录成绩仅限本班——recordResultsForClass
 * 校验教师任教班级归属；校区按校+年级录入路径（recordResultsSchool）限
 * admin/staff（教师无「全校区学员」的归属语义）。
 */
class ExamPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->canAccessAdmin();
    }

    public function view(User $user, Exam $exam): bool
    {
        return $user->canAccessAdmin();
    }

    /**
     * 培训班录入：admin/staff 全量；教师仅本班（course_class 归属）。
     */
    public function recordResultsForClass(User $user, CourseClass $class): bool
    {
        if ($user->canManageOperations()) {
            return true;
        }

        $teacher = $user->teacher;

        return $teacher !== null && $class->teacher_id === $teacher->id;
    }

    /**
     * 校区按校+年级录入：admin/staff only（P1-3 收窄，教师无归属语义）。
     */
    public function recordResultsSchool(User $user): bool
    {
        return $user->canManageOperations();
    }

    public function create(User $user): bool
    {
        return $user->canManageOperations();
    }

    public function update(User $user, Exam $exam): bool
    {
        return $user->canManageOperations();
    }

    public function delete(User $user, Exam $exam): bool
    {
        return $user->canManageOperations();
    }
}
