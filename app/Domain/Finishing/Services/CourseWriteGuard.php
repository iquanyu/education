<?php

namespace App\Domain\Finishing\Services;

use App\Domain\Catalog\Data\CourseStatus;
use App\Domain\Catalog\Models\Course;
use App\Domain\Scheduling\Models\CourseClass;
use Illuminate\Validation\ValidationException;

/**
 * 已结课写防线（老仓 CourseWriteGuard 移植，矩阵 #16 只读档案口径）：
 * 结课课程/班级上的业务写操作（报名/考勤/补课/缴费/退费/排课/转班）全拒。
 */
class CourseWriteGuard
{
    public function assertCourseWritable(Course $course): void
    {
        // 原始状态直读：内存实例可能被 forceFill 后未保存（老仓同款防御）
        $status = $course->getRawOriginal('status', $course->status);

        if ((is_string($status) ? $status : $status->value) === CourseStatus::Finished->value) {
            throw ValidationException::withMessages([
                'course' => "课程【{$course->name}】已结课，不能进行业务写操作",
            ]);
        }
    }

    public function assertClassWritable(CourseClass $class): void
    {
        $courseStatus = $class->relationLoaded('course')
            ? $class->course->getRawOriginal('status', $class->course->status)
            : Course::query()->whereKey($class->course_id)->value('status');

        $statusValue = is_string($courseStatus) ? $courseStatus : $courseStatus?->value;

        if ($statusValue === CourseStatus::Finished->value) {
            $courseName = Course::query()->whereKey($class->course_id)->value('name') ?? '#'.$class->course_id;
            throw ValidationException::withMessages([
                'course' => "课程【{$courseName}】已结课，不能进行业务写操作",
            ]);
        }
    }
}
