<?php

namespace App\Domain\Attendance\Query;

use App\Domain\Attendance\Models\AttendanceRecord;
use App\Domain\Catalog\Data\CourseStatus;
use App\Domain\Enrollment\Data\EnrollmentStatus;
use App\Domain\Enrollment\Models\Enrollment;
use App\Domain\Scheduling\Data\ClassStatus;
use App\Domain\Scheduling\Models\CourseClass;
use App\Domain\Scheduling\Models\CourseClassSuspension;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * 教学日历读侧（老仓 buildCalendarData 移植 + 矩阵清单 #7 新行为）。
 *
 * 与老仓的关键差异：停课班级**上日历**——区间内课次只读上色标「已停课」、
 * 不计待点名、不进漏点名（老仓整个 inactive 班级不上日历）。
 */
class CalendarQuery
{
    /**
     * 某月日历：每天命中课表的班级条目（含打卡状态与停课区间标记）。
     *
     * @return array<string, array<int, array<string, mixed>>> Y-m-d => entries
     */
    public function month(string $month, ?User $viewer): array
    {
        $start = Carbon::parse($month.'-01')->startOfMonth();
        $end = $start->copy()->endOfMonth();

        $classes = $this->classesForViewer($viewer, $start, $end);

        if ($classes->isEmpty()) {
            return [];
        }

        $courseFinished = $this->courseFinishedMap($classes);
        $suspensions = $this->suspensionsMap($classes);
        $enrolledCounts = $this->enrolledCounts($classes);
        $markedCounts = $this->markedCounts($classes, $start, $end);

        $calendar = [];

        foreach ($classes as $class) {
            $isCourseFinished = $courseFinished[$class->course_id] ?? false;

            foreach ($class->class_dates ?? [] as $dateStr) {
                if ($dateStr < $start->toDateString() || $dateStr > $end->toDateString()) {
                    continue;
                }

                $date = Carbon::parse($dateStr);
                $isSuspended = ($suspensions[$class->id] ?? collect())
                    ->contains(fn (CourseClassSuspension $s) => $s->covers($date));

                $key = "{$class->id}|{$dateStr}";
                $enrolled = $enrolledCounts[$key] ?? 0;
                $marked = $markedCounts[$key] ?? 0;
                $notMarked = max(0, $enrolled - $marked);

                // 待点名：有在读未点 且 日期≤今天 且 班级未结课 且 课程未结课
                // 且 不在停课区间内（矩阵 #7：区间内不计待点名/不进提醒）
                $needsAttendance = ! $isSuspended
                    && $class->status !== ClassStatus::Finished
                    && ! $isCourseFinished
                    && ! $date->isFuture()
                    && $notMarked > 0;

                $calendar[$dateStr][] = [
                    'classId' => $class->id,
                    'className' => $class->name,
                    'courseName' => $class->course->name,
                    'teacherName' => $class->teacher?->name,
                    'status' => $class->status->value,
                    'suspended' => $isSuspended,
                    'finished' => $class->status === ClassStatus::Finished,
                    'hasAttendance' => $enrolled > 0 && $notMarked === 0,
                    'needsAttendance' => $needsAttendance,
                    'markedCount' => $marked,
                    'studentCount' => $enrolled,
                ];
            }
        }

        ksort($calendar);

        return $calendar;
    }

    /**
     * 某日班级列表（老仓 classesOnDate，口径同 month）。
     *
     * @return array<int, array<string, mixed>>
     */
    public function day(string $dateStr, ?User $viewer): array
    {
        $month = $this->month(substr($dateStr, 0, 7), $viewer);

        return $month[$dateStr] ?? [];
    }

    /**
     * 班级范围：active + inactive + finished（结课班级历史仍上日历）；
     * teacher 只看本班，无任教档案则空。
     *
     * @return Collection<int, CourseClass>
     */
    protected function classesForViewer(?User $viewer, Carbon $start, Carbon $end): Collection
    {
        $query = CourseClass::query()
            ->whereIn('status', [ClassStatus::Active, ClassStatus::Inactive, ClassStatus::Finished])
            ->with(['course:id,name,status', 'teacher:id,name']);

        if ($viewer !== null && ! $viewer->canManageOperations()) {
            $teacherId = $viewer->teacher?->id;

            if ($teacherId === null) {
                return collect();
            }

            $query->where('teacher_id', $teacherId);
        }

        return $query->get()
            ->filter(fn (CourseClass $class) => collect($class->class_dates ?? [])
                ->contains(fn (string $d) => $d >= $start->toDateString() && $d <= $end->toDateString()))
            ->values();
    }

    /**
     * @param  Collection<int, CourseClass>  $classes
     * @return array<int, bool>
     */
    protected function courseFinishedMap(Collection $classes): array
    {
        return $classes
            ->mapWithKeys(fn (CourseClass $class) => [
                $class->course_id => $class->course->status === CourseStatus::Finished,
            ])
            ->all();
    }

    /**
     * 各班停课区间（含已关闭的历史区间——复课后的历史日期仍要只读显示）。
     *
     * @param  Collection<int, CourseClass>  $classes
     * @return array<int, Collection<int, CourseClassSuspension>>
     */
    protected function suspensionsMap(Collection $classes): array
    {
        $classIds = $classes->pluck('id')->all();

        return CourseClassSuspension::query()
            ->whereIn('course_class_id', $classIds)
            ->get()
            ->groupBy('course_class_id')
            ->all();
    }

    /**
     * 各班各日应点人数：active 班级数在读（isEnrolledOnDate）；
     * finished 班级含 finished 报名（finished-history 口径：历史只读含全部报名）。
     *
     * @param  Collection<int, CourseClass>  $classes
     * @return array<string, int> "classId|Y-m-d" => count
     */
    protected function enrolledCounts(Collection $classes): array
    {
        $counts = [];

        foreach ($classes as $class) {
            $statuses = [EnrollmentStatus::Active];

            if ($class->status === ClassStatus::Finished) {
                $statuses[] = EnrollmentStatus::Finished;
            }

            $rows = Enrollment::query()
                ->where('course_class_id', $class->id)
                ->whereIn('status', $statuses)
                ->get(['student_id', 'enrolled_at']);

            foreach ($class->class_dates ?? [] as $dateStr) {
                $counts["{$class->id}|{$dateStr}"] = $rows
                    ->filter(fn (Enrollment $e) => $e->enrolled_at === null
                        || $e->enrolled_at->toDateString() <= $dateStr)
                    ->count();
            }
        }

        return $counts;
    }

    /**
     * 各班各日已点人数（只统计在籍学员——补课访客记录不计入本班已点）。
     *
     * @param  Collection<int, CourseClass>  $classes
     * @return array<string, int> "classId|Y-m-d" => count
     */
    protected function markedCounts(Collection $classes, Carbon $start, Carbon $end): array
    {
        $classIds = $classes->pluck('id')->all();

        // date cast 半开区间（纪律 #13）：闭区间字符串边界在月末最后一天会漏记录
        // （存库 'Y-m-d 00:00:00' > 边界 'Y-m-d'）
        $records = AttendanceRecord::query()
            ->whereIn('course_class_id', $classIds)
            ->where('class_date', '>=', $start->toDateString())
            ->where('class_date', '<', $end->copy()->addDay()->toDateString())
            ->get(['course_class_id', 'student_id', 'class_date', 'status']);

        // 在籍集合（复用 enrolledCounts 的口径：先按班取名单，再按日过滤）
        $counts = [];

        foreach ($classes as $class) {
            $statuses = [EnrollmentStatus::Active];

            if ($class->status === ClassStatus::Finished) {
                $statuses[] = EnrollmentStatus::Finished;
            }

            $enrollments = Enrollment::query()
                ->where('course_class_id', $class->id)
                ->whereIn('status', $statuses)
                ->get(['student_id', 'enrolled_at']);

            $classRecords = $records->where('course_class_id', $class->id);

            foreach ($class->class_dates ?? [] as $dateStr) {
                $enrolledIds = $enrollments
                    ->filter(fn (Enrollment $e) => $e->enrolled_at === null
                        || $e->enrolled_at->toDateString() <= $dateStr)
                    ->pluck('student_id')
                    ->all();

                $dayStart = Carbon::parse($dateStr)->startOfDay();
                $dayEnd = $dayStart->copy()->addDay();

                // 在籍学员中当天有记录的人数（makeup 展示行也算已处理）
                $marked = $classRecords
                    ->filter(fn (AttendanceRecord $r) => $r->class_date >= $dayStart && $r->class_date < $dayEnd)
                    ->pluck('student_id')
                    ->intersect($enrolledIds)
                    ->count();

                $counts["{$class->id}|{$dateStr}"] = $marked;
            }
        }

        return $counts;
    }
}
