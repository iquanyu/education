<?php

namespace App\Domain\Enrollment\Query;

use App\Domain\Enrollment\Data\EnrollmentStatus;
use App\Domain\Enrollment\Models\Enrollment;
use App\Domain\Scheduling\Models\CourseClass;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * 考勤域消费的报名读侧（跨域读走 Query，.ai/rules 域间调用纪律）。
 *
 * 口径（finished-history.md）：写操作（点名/补课）只算 active 报名；
 * 历史/统计/导出的读查询按调用方要求包含 finished。
 */
class AttendanceRosterQuery
{
    /**
     * 班级在读报名（点名名单基础），按学员姓名排序。
     *
     * @return Collection<int, Enrollment>
     */
    public function activeForClass(CourseClass $class): Collection
    {
        return Enrollment::query()
            ->where('course_class_id', $class->id)
            ->where('status', EnrollmentStatus::Active)
            ->with('student:id,name')
            ->get()
            ->sortBy('student.name')
            ->values();
    }

    /**
     * 班级历史报名（含 finished，结课班级点名页回看历史考勤用）。
     *
     * @return Collection<int, Enrollment>
     */
    public function historyForClass(CourseClass $class): Collection
    {
        return Enrollment::query()
            ->where('course_class_id', $class->id)
            ->whereIn('status', [EnrollmentStatus::Active, EnrollmentStatus::Finished])
            ->with('student:id,name')
            ->get()
            ->sortBy('student.name')
            ->values();
    }

    /**
     * 学员在该班级是否有生效日期当天在读的报名（在籍判定）。
     *
     * enrolled_at 为空视为从头在读（与老仓 isEnrolledOnDate 一致）。
     * 日期比较用「次日零点前」半开区间：date cast 存库带时间部分
     * （'Y-m-d 00:00:00'），字符串等值/直接比较不可靠。
     */
    public function isActiveOnDate(CourseClass $class, int $studentId, Carbon $date): bool
    {
        return Enrollment::query()
            ->where('course_class_id', $class->id)
            ->where('student_id', $studentId)
            ->where('status', EnrollmentStatus::Active)
            ->where(function ($query) use ($date) {
                $endOfToday = $date->copy()->addDay()->startOfDay();

                $query->whereNull('enrolled_at')->orWhere('enrolled_at', '<', $endOfToday);
            })
            ->exists();
    }
}
