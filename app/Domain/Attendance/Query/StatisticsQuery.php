<?php

namespace App\Domain\Attendance\Query;

use App\Domain\Attendance\Data\AttendanceStatus;
use App\Domain\Attendance\Models\AttendanceRecord;
use App\Domain\Catalog\Data\CourseStatus;
use App\Domain\Catalog\Models\Course;
use App\Domain\Enrollment\Models\Enrollment;
use App\Domain\Scheduling\Models\CourseClass;
use App\Domain\Scheduling\Models\CourseClassSuspension;
use Illuminate\Support\Carbon;

/**
 * 考勤统计读侧（老仓 buildStatistics 移植）。
 *
 * 分母 = 课表日期 ∈ 查询区间且 ≤ 今天、≥ 学员报名日；
 * 出勤数 = present + makeup + 已补回的 leave（原班 makeup 展示行天然计入）。
 */
class StatisticsQuery
{
    /**
     * 课程是否已结课：直查不依赖关系预载（调用链上游可能 load 过
     * course:id,name 部分列，status 为 null 会把 finished 误判为未结课）。
     */
    protected function isCourseFinished(CourseClass $class): bool
    {
        $status = Course::query()->whereKey($class->course_id)->value('status');

        return (is_string($status) ? $status : $status?->value) === CourseStatus::Finished->value;
    }

    /**
     * @param  array{class_id: int, date_from?: string|null, date_to?: string|null}  $filters
     * @return array<string, mixed>
     */
    public function forClass(array $filters): array
    {
        $class = CourseClass::query()->findOrFail((int) $filters['class_id']);

        $from = isset($filters['date_from']) && $filters['date_from'] !== ''
            ? Carbon::parse($filters['date_from'])->toDateString()
            : ($class->class_dates[0] ?? today()->toDateString());
        $to = isset($filters['date_to']) && $filters['date_to'] !== ''
            ? Carbon::parse($filters['date_to'])->toDateString()
            : today()->toDateString();

        // 课程结课时含 finished 报名（finished-history 口径）
        $courseFinished = $this->isCourseFinished($class);
        $statuses = $courseFinished ? ['active', 'finished'] : ['active'];

        $suspensions = CourseClassSuspension::query()
            ->where('course_class_id', $class->id)
            ->get();

        $dates = collect($class->class_dates ?? [])
            ->filter(fn (string $d) => $d >= $from && $d <= $to && $d <= today()->toDateString())
            ->values()
            ->all();

        $records = AttendanceRecord::query()
            ->where('course_class_id', $class->id)
            ->get();

        $rows = [];

        foreach ($statuses as $status) {
            $enrollments = Enrollment::query()
                ->where('course_class_id', $class->id)
                ->where('status', $status)
                ->with('student:id,name')
                ->get();

            foreach ($enrollments as $enrollment) {
                $studentDates = array_values(array_filter(
                    $dates,
                    fn (string $d) => $enrollment->enrolled_at === null || $enrollment->enrolled_at->toDateString() <= $d,
                ));

                $present = 0;
                $leave = 0;
                $makeup = 0;

                foreach ($studentDates as $dateStr) {
                    $record = $records->first(function (AttendanceRecord $r) use ($enrollment, $dateStr) {
                        return $r->student_id === $enrollment->student_id
                            && $r->class_date->toDateString() === $dateStr;
                    });

                    if ($record === null) {
                        continue;
                    }

                    if ($record->status === AttendanceStatus::Present) {
                        $present++;
                    } elseif ($record->status === AttendanceStatus::Makeup) {
                        $makeup++;
                    } elseif ($record->status === AttendanceStatus::Leave) {
                        $leave++;
                    }
                }

                // 出勤数 = present + makeup（已完成补课的原班行为 makeup）
                $attended = $present + $makeup;
                $expected = count($studentDates);
                $rate = $expected > 0 ? round($attended / $expected * 100, 2) : 0.0;

                $rows[] = [
                    'studentId' => $enrollment->student_id,
                    'studentName' => $enrollment->student->name,
                    'expected' => $expected,
                    'present' => $present,
                    'leave' => $leave,
                    'makeup' => $makeup,
                    'attended' => $attended,
                    'rate' => $rate,
                ];
            }
        }

        // 停课区间标记（前端展示「区间内课次不计」说明）
        $suspensionRanges = $suspensions
            ->map(fn (CourseClassSuspension $s) => [
                'startedOn' => $s->started_on->toDateString(),
                'endedOn' => $s->ended_on?->toDateString(),
            ])
            ->values()
            ->all();

        return [
            'class' => [
                'id' => $class->id,
                'name' => $class->name,
                'courseName' => $class->course->name,
                'status' => $class->status->value,
            ],
            'dates' => $dates,
            'rows' => $rows,
            'suspensionRanges' => $suspensionRanges,
        ];
    }

    /**
     * 班级详情「考勤」Tab：学员 × 日期矩阵。
     *
     * @return array<string, mixed>
     */
    public function matrixForClass(CourseClass $class): array
    {
        $courseFinished = $this->isCourseFinished($class);
        $statuses = $courseFinished ? ['active', 'finished'] : ['active'];

        $dates = collect($class->class_dates ?? [])
            ->filter(fn (string $d) => $d <= today()->toDateString())
            ->values()
            ->all();

        $records = AttendanceRecord::query()
            ->where('course_class_id', $class->id)
            ->get();

        $suspensions = CourseClassSuspension::query()
            ->where('course_class_id', $class->id)
            ->get();

        // 标记停课区间内日期（只读上色）
        $suspendedDates = [];

        foreach ($dates as $dateStr) {
            $date = Carbon::parse($dateStr);

            if ($suspensions->contains(fn (CourseClassSuspension $s) => $s->covers($date))) {
                $suspendedDates[] = $dateStr;
            }
        }

        $students = [];

        foreach ($statuses as $status) {
            $enrollments = Enrollment::query()
                ->where('course_class_id', $class->id)
                ->where('status', $status)
                ->with('student:id,name')
                ->orderBy('student_id')
                ->get();

            foreach ($enrollments as $enrollment) {
                $cells = [];

                foreach ($dates as $dateStr) {
                    if ($enrollment->enrolled_at !== null && $enrollment->enrolled_at->toDateString() > $dateStr) {
                        $cells[$dateStr] = ['status' => 'not_enrolled', 'label' => '—'];

                        continue;
                    }

                    $record = $records->first(function (AttendanceRecord $r) use ($enrollment, $dateStr) {
                        return $r->student_id === $enrollment->student_id
                            && $r->class_date->toDateString() === $dateStr;
                    });

                    $cells[$dateStr] = $record === null
                        ? ['status' => 'none', 'label' => '未点']
                        : ['status' => $record->status->value, 'label' => $record->status->label()];
                }

                $students[] = [
                    'studentId' => $enrollment->student_id,
                    'studentName' => $enrollment->student->name,
                    'cells' => $cells,
                ];
            }
        }

        return [
            'dates' => $dates,
            'suspendedDates' => $suspendedDates,
            'students' => $students,
        ];
    }
}
