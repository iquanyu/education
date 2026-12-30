<?php

namespace App\Domain\Enrollment\Query;

use App\Domain\Enrollment\Models\Enrollment;
use App\Domain\Scheduling\Models\CourseClass;
use Carbon\CarbonInterface;

/**
 * 报名单条读侧（跨域读入口，如计费域取报名日）。
 */
class EnrollmentQuery
{
    /**
     * 学员在某班级的报名日（无报名返回 null）。
     */
    public function enrolledAtFor(CourseClass $class, int $studentId): ?CarbonInterface
    {
        return Enrollment::query()
            ->where('course_class_id', $class->id)
            ->where('student_id', $studentId)
            ->value('enrolled_at');
    }
}
