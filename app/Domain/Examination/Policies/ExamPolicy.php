<?php

namespace App\Domain\Examination\Policies;

use App\Domain\Examination\Models\Exam;
use App\Models\User;

/**
 * 考试策略：查看与录成绩 = 全教学角色（admin/staff/teacher）；
 * 考试档案管理（建/改/删）= admin/staff。
 *
 * 教师越权修复（重构方案 P1-3）：录成绩仅限本班——recordResults 额外校验
 * 目标班级归属（见 ExamResultEntryService::assertCanRecord）。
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

    public function recordResults(User $user): bool
    {
        return $user->canAccessAdmin();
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
