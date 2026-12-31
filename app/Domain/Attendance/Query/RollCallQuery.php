<?php

namespace App\Domain\Attendance\Query;

use App\Domain\Attendance\Data\AttendanceStatus;
use App\Domain\Attendance\Models\AttendanceRecord;
use App\Domain\Attendance\Models\AttendanceRecordHistory;
use App\Domain\Catalog\Data\CourseStatus;
use App\Domain\Catalog\Models\Course;
use App\Domain\Enrollment\Query\AttendanceRosterQuery;
use App\Domain\Scheduling\Data\ClassStatus;
use App\Domain\Scheduling\Models\CourseClass;
use Illuminate\Support\Carbon;

/**
 * 点名页读侧（老仓 buildCreateFormData 移植）。
 */
class RollCallQuery
{
    public function __construct(
        protected AttendanceRosterQuery $roster,
        protected MakeupTargetQuery $makeups,
    ) {}

    /**
     * 点名页数据：可选日期、学员名单（含已有记录回填）、状态历史、补录窗口。
     *
     * @return array<string, mixed>
     */
    public function formData(CourseClass $class, ?string $date): array
    {
        $backfillDays = (int) config('attendance.backfill_days');
        $earliest = today()->subDays($backfillDays);

        // 结课班级点名页转只读档案：补打窗口不再适用，可回看全部已上日期
        $readHistory = $this->isClassHistory($class);

        // 可选上课日 = 课表中 ≤ 今天且 ≥ 窗口下限的日期（结课班级不受窗口限制）
        $availableDates = collect($class->class_dates ?? [])
            ->filter(fn (string $d) => $d <= today()->toDateString()
                && ($readHistory || $d >= $earliest->toDateString()))
            ->values()
            ->all();

        // 默认日期：指定日期，否则最后一个可选日期
        $selected = $date !== null && in_array($date, $availableDates, true)
            ? $date
            : ($availableDates[count($availableDates) - 1] ?? null);

        $students = [];
        $makeupHints = ['pending' => [], 'completed' => [], 'visitors' => []];

        if ($selected !== null) {
            $students = $this->studentsForDate($class, Carbon::parse($selected));
            $makeupHints = $this->makeups->hintsForClassDate($class, $selected);
        }

        return [
            'classId' => $class->id,
            'className' => $class->name,
            'availableDates' => $availableDates,
            'selectedDate' => $selected,
            'backfillDays' => $backfillDays,
            'earliestAllowedDate' => $earliest->toDateString(),
            'students' => $students,
            'makeupHints' => $makeupHints,
            'readHistory' => $readHistory,
        ];
    }

    /**
     * 班级/课程已结课：点名页转只读历史档案（名单含 finished、不受补打窗口限制）。
     *
     * 课程状态直查不依赖关系预载（course:id,name 部分列会让 status 为 null）。
     */
    protected function isClassHistory(CourseClass $class): bool
    {
        $courseStatus = Course::query()->whereKey($class->course_id)->value('status');
        $courseStatusValue = is_string($courseStatus) ? $courseStatus : $courseStatus?->value;

        return $class->status === ClassStatus::Finished
            || $courseStatusValue === CourseStatus::Finished->value;
    }

    /**
     * 某日期的点名名单：在读学员 + 已有记录回填 + 状态历史。
     *
     * @return array<int, array<string, mixed>>
     */
    public function studentsForDate(CourseClass $class, Carbon $date): array
    {
        // 结课班级回看历史：名单含 finished 报名（AttendanceRosterQuery 口径，
        // 写操作仍只算 active——RollCallService 结课防线不变）
        $enrollments = $this->isClassHistory($class)
            ? $this->roster->historyForClass($class)
            : $this->roster->activeForClass($class);

        $enrollments = $enrollments
            ->filter(fn ($e) => $e->enrolled_at === null || $e->enrolled_at->lte($date));

        if ($enrollments->isEmpty()) {
            return [];
        }

        $studentIds = $enrollments->pluck('student_id')->all();

        $records = AttendanceRecord::query()
            ->where('course_class_id', $class->id)
            ->whereIn('student_id', $studentIds)
            ->onDate($date)
            ->get()
            ->keyBy('student_id');

        $histories = AttendanceRecordHistory::query()
            ->where('course_class_id', $class->id)
            ->whereIn('student_id', $studentIds)
            ->onDate($date)
            ->with('changer:id,name')
            ->orderBy('id')
            ->get();

        /** @var array<int, array<int, AttendanceRecordHistory>> $historiesByStudent */
        $historiesByStudent = [];

        foreach ($histories as $history) {
            $historiesByStudent[$history->student_id][] = $history;
        }

        $rows = [];

        foreach ($enrollments as $enrollment) {
            $studentId = $enrollment->student_id;
            $record = $records->get($studentId);

            $historyRows = [];

            foreach ($historiesByStudent[$studentId] ?? [] as $h) {
                $historyRows[] = [
                    'from' => $h->from_status?->label() ?? '（首次）',
                    'to' => $h->to_status->label(),
                    'remark' => $h->remark,
                    'changerName' => $h->changer?->name,
                    'changedAt' => $h->created_at?->format('m-d H:i'),
                ];
            }

            $rows[] = [
                'studentId' => $studentId,
                'studentName' => $enrollment->student->name,
                // 已有记录回填（默认出勤）
                'status' => $record?->status->value ?? AttendanceStatus::Present->value,
                'remark' => $record?->remark,
                'existing' => $record !== null,
                'histories' => $historyRows,
            ];
        }

        return $rows;
    }
}
