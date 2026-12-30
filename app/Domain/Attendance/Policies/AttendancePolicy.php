<?php

namespace App\Domain\Attendance\Policies;

use App\Domain\Scheduling\Models\CourseClass;
use App\Models\User;

/**
 * 考勤策略（矩阵 §2.5：教师可点名本班——教师是 Web 真实用户，点名场景在手机）。
 *
 * 查看（日历/点名页/历史）复用 ClassPolicy::view（Scheduling 域，同款 teacher 收窄）；
 * 本策略只补充点名写 ability：admin/staff 全量，教师限本班。
 */
class AttendancePolicy
{
    public function record(User $user, CourseClass $class): bool
    {
        if ($user->canManageOperations()) {
            return true;
        }

        // 教师可点名自己任教的班级（无任教班级一律 403）
        $teacher = $user->teacher;

        return $teacher !== null && $class->teacher_id === $teacher->id;
    }
}
