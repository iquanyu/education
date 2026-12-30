<?php

namespace App\Domain\Attendance\Query;

use App\Domain\Access\Data\Sensitive;
use App\Domain\Attendance\Models\AttendanceRecord;
use App\Domain\Enrollment\Models\Enrollment;
use App\Domain\Scheduling\Data\ClassStatus;
use App\Domain\Scheduling\Models\CourseClass;
use App\Domain\Scheduling\Models\CourseClassSuspension;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * 漏点名报告读侧（老仓 buildGapsReport 移植 + 矩阵 #7）。
 *
 * unmarked = (课表日期 ≤ 今天 ∩ 查询区间) × (active 报名且报名日 ≤ 日期) 中
 * 无任何考勤记录的组合；
 * **排除停课区间内日期**（区间内不计漏点名）与**结课班级**（老仓 inactive 同样排除）。
 */
class GapQuery
{
    /**
     * @return array{unmarked: Collection<int, GapRowDto>, leaves: Collection<int, GapRowDto>, summary: array<string, int>}
     */
    public function report(string $from, string $to, ?User $viewer): array
    {
        $fromDate = Carbon::parse($from)->startOfDay();
        $toDate = Carbon::parse($to)->endOfDay();
        $today = today();

        $classes = $this->classesForViewer($viewer);

        $unmarked = collect();
        $leaveRows = collect();

        foreach ($classes as $class) {
            $suspensions = CourseClassSuspension::query()
                ->where('course_class_id', $class->id)
                ->get();

            foreach ($class->class_dates ?? [] as $dateStr) {
                if ($dateStr < $fromDate->toDateString() || $dateStr > $toDate->toDateString()) {
                    continue;
                }

                $date = Carbon::parse($dateStr);

                if ($date->isFuture()) {
                    continue;
                }

                // 矩阵 #7：停课区间内的日期不计漏点名
                $covered = $suspensions->contains(fn (CourseClassSuspension $s) => $s->covers($date));

                if ($covered) {
                    continue;
                }

                // 该日期在读学员
                $enrolled = Enrollment::query()
                    ->where('course_class_id', $class->id)
                    ->where('status', 'active')
                    ->where(function ($q) use ($date) {
                        $endOfToday = $date->copy()->addDay()->startOfDay();

                        $q->whereNull('enrolled_at')->orWhere('enrolled_at', '<', $endOfToday);
                    })
                    ->with('student:id,name,parent_name,parent_phone')
                    ->get();

                if ($enrolled->isEmpty()) {
                    continue;
                }

                $records = AttendanceRecord::query()
                    ->where('course_class_id', $class->id)
                    ->onDate($date)
                    ->get()
                    ->keyBy('student_id');

                foreach ($enrolled as $enrollment) {
                    $record = $records->get($enrollment->student_id);

                    if ($record === null) {
                        $unmarked->push(GapRowDto::unmarked($class, $dateStr, $enrollment));
                    } elseif ($record->status->value === 'leave') {
                        $leaveRows->push(GapRowDto::leave($class, $dateStr, $enrollment, $record));
                    }
                }
            }
        }

        $unmarked = $unmarked->sortBy([['date', 'asc'], ['studentId', 'asc']])->values();
        $leaveRows = $leaveRows->sortBy([['date', 'asc'], ['studentId', 'asc']])->values();

        return [
            'unmarked' => $unmarked,
            'leaves' => $leaveRows,
            'summary' => [
                'unmarkedCount' => $unmarked->count(),
                'leaveCount' => $leaveRows->count(),
            ],
        ];
    }

    /**
     * @return Collection<int, CourseClass>
     */
    protected function classesForViewer(?User $viewer): Collection
    {
        $query = CourseClass::query()
            ->where('status', ClassStatus::Active)
            ->with('course:id,name');

        if ($viewer !== null && ! $viewer->canManageOperations()) {
            $teacherId = $viewer->teacher?->id;

            if ($teacherId === null) {
                return collect();
            }

            $query->where('teacher_id', $teacherId);
        }

        return $query->get();
    }
}

/**
 * 漏点/请假行 DTO（parent_phone 声明 PII，中央脱敏）。
 */
class GapRowDto
{
    public function __construct(
        public string $date,
        public int $classId,
        public string $className,
        public string $courseName,
        public int $studentId,
        public string $studentName,
        public ?string $parentName,
        #[Sensitive]
        public ?string $parentPhone,
        public ?string $remark = null,
    ) {}

    public static function unmarked(CourseClass $class, string $date, Enrollment $enrollment): self
    {
        return new self(
            date: $date,
            classId: $class->id,
            className: $class->name,
            courseName: $class->course->name,
            studentId: $enrollment->student_id,
            studentName: $enrollment->student->name,
            parentName: $enrollment->student->parent_name,
            parentPhone: $enrollment->student->parent_phone,
        );
    }

    public static function leave(CourseClass $class, string $date, Enrollment $enrollment, AttendanceRecord $record): self
    {
        return new self(
            date: $date,
            classId: $class->id,
            className: $class->name,
            courseName: $class->course->name,
            studentId: $enrollment->student_id,
            studentName: $enrollment->student->name,
            parentName: $enrollment->student->parent_name,
            parentPhone: $enrollment->student->parent_phone,
            remark: $record->remark,
        );
    }
}
