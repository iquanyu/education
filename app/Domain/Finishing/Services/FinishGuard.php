<?php

namespace App\Domain\Finishing\Services;

use App\Domain\Attendance\Data\MakeupStatus;
use App\Domain\Attendance\Models\MakeupClass;
use App\Domain\Billing\Services\Installments\InstallmentService;
use App\Domain\Catalog\Models\Course;
use App\Domain\Enrollment\Data\EnrollmentStatus;
use App\Domain\Scheduling\Models\CourseClass;
use App\Domain\Student\Models\Student;
use App\Support\Money;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * 结课防线（老仓 CourseFinishService 四硬阻断 + 三提示拆出，
 * 课程结课与班级结课（Phase 7 切片 8）共用）。
 *
 * 四硬阻断：漏点名（今日零标记跳过）/ 待补课（双向）/ 月缴未结清
 * （requireCurrentMonthPaid）/ 同课多班重复。
 * 三提示：未来课表作废 / 历史欠款 / pre_finished_balance 预告。
 */
class FinishGuard
{
    public function __construct(
        protected InstallmentService $installments,
    ) {}

    /**
     * 课程结课预检（CourseFinishTest 断言的口径真相源）。
     *
     * @param  Collection<int, CourseClass>  $classes
     * @return array{blocked: bool, blockers: list<array<string, mixed>>, warnings: list<array<string, mixed>>}
     */
    public function coursePreflight(Course $course, Collection $classes): array
    {
        $classIds = $classes->pluck('id')->map(fn ($id): int => (int) $id)->pipe(fn ($ids): array => array_values($ids->all()));
        $enrollments = $this->activeEnrollments($classIds);

        $blockers = array_values(array_filter([
            $this->attendanceBlocker($classes, $enrollments),
            $this->makeupBlocker($classIds),
            $this->monthlyBlocker($classes, $enrollments),
            $this->duplicateEnrollmentBlocker($course),
        ]));

        $warnings = array_values(array_filter([
            $this->scheduleWarning($classes),
            $this->historicalDebtWarning($course, $classes, $enrollments),
        ]));

        return [
            'blocked' => $blockers !== [],
            'blockers' => $blockers,
            'warnings' => $warnings,
        ];
    }

    /**
     * @param  list<int>  $classIds
     * @return Collection<int, object{course_class_id: int, student_id: int, enrolled_at: string|null}>
     */
    public function activeEnrollments(array $classIds, bool $lockForUpdate = false): Collection
    {
        if ($classIds === []) {
            return collect();
        }

        $query = DB::table('enrollments')
            ->whereIn('course_class_id', $classIds)
            ->where('status', EnrollmentStatus::Active->value)
            ->orderBy('course_class_id')
            ->orderBy('student_id');

        if ($lockForUpdate) {
            $query->lockForUpdate();
        }

        /** @var Collection<int, object{course_class_id: int, student_id: int, enrolled_at: string|null}> */
        return $query->get();
    }

    /**
     * 轻量考勤索引：class_id|date => [student_id => true]。
     *
     * @param  list<int>  $classIds
     * @return array<string, array<int, true>>
     */
    protected function markedAttendanceIndex(array $classIds, string $operator, string $date): array
    {
        if ($classIds === []) {
            return [];
        }

        $rows = DB::table('attendance_records')
            ->whereIn('course_class_id', $classIds)
            ->whereDate('class_date', $operator, $date)
            ->distinct()
            ->get(['course_class_id', 'class_date', 'student_id']);

        $index = [];

        foreach ($rows as $row) {
            $index[$row->course_class_id.'|'.substr((string) $row->class_date, 0, 10)][(int) $row->student_id] = true;
        }

        return $index;
    }

    /**
     * @param  Collection<int, CourseClass>  $classes
     * @param  Collection<int, object{course_class_id: int, student_id: int, enrolled_at: string|null}>  $enrollments
     * @return array<string, mixed>|null
     */
    protected function attendanceBlocker(Collection $classes, Collection $enrollments): ?array
    {
        $today = now()->toDateString();
        $marked = $this->markedAttendanceIndex($classes->pluck('id')->map(fn ($id): int => (int) $id)->pipe(fn ($ids): array => array_values($ids->all())), '<=', $today);
        $details = [];
        $studentNames = Student::query()
            ->whereIn('id', $enrollments->pluck('student_id'))
            ->pluck('name', 'id');

        foreach ($classes as $class) {
            $classEnrollments = $enrollments->where('course_class_id', $class->id);

            foreach ($class->class_dates ?? [] as $date) {
                if ($date > $today) {
                    continue;
                }

                $markedStudentIds = $marked[$class->id.'|'.$date] ?? [];

                // 今日零标记不算漏点名（尚未上课）
                if ($date === $today && $markedStudentIds === []) {
                    continue;
                }

                foreach ($classEnrollments as $enrollment) {
                    if (! $this->isEnrolledOnDate($enrollment->enrolled_at, $date)) {
                        continue;
                    }

                    if (isset($markedStudentIds[(int) $enrollment->student_id])) {
                        continue;
                    }

                    $details[] = [
                        'class_id' => (int) $class->id,
                        'class_name' => $class->name,
                        'student_id' => (int) $enrollment->student_id,
                        'student_name' => $studentNames[(int) $enrollment->student_id] ?? null,
                        'date' => $date,
                    ];
                }
            }
        }

        if ($details === []) {
            return null;
        }

        return [
            'type' => 'attendance_incomplete',
            'label' => '有 '.count($details).' 条历史或已开课考勤未点名',
            'count' => count($details),
            'href' => '/admin/attendance/roll-call?class_id='.$details[0]['class_id'].'&date='.$details[0]['date'],
            'details' => $details,
        ];
    }

    /**
     * @param  list<int>  $classIds
     * @return array<string, mixed>|null
     */
    protected function makeupBlocker(array $classIds): ?array
    {
        if ($classIds === []) {
            return null;
        }

        $pending = MakeupClass::query()
            ->with(['student:id,name', 'originalClass:id,name', 'makeupClass:id,name'])
            ->where('status', MakeupStatus::Pending->value)
            ->where(function ($query) use ($classIds): void {
                $query->whereIn('original_class_id', $classIds)
                    ->orWhereIn('makeup_class_id', $classIds);
            })
            ->orderBy('id')
            ->get();

        if ($pending->isEmpty()) {
            return null;
        }

        return [
            'type' => 'pending_makeups',
            'label' => "有 {$pending->count()} 条待完成补课",
            'count' => $pending->count(),
            'href' => '/admin/attendance/roll-call?class_id='.$pending->first()->original_class_id.'&date='.$pending->first()->original_date->toDateString(),
            'details' => $pending->map(fn (MakeupClass $makeup): array => [
                'id' => (int) $makeup->id,
                'student_id' => (int) $makeup->student_id,
                'student_name' => $makeup->student?->name,
                'original_class' => $makeup->originalClass?->name,
                'makeup_class' => $makeup->makeupClass?->name,
                'makeup_date' => $makeup->makeup_date->toDateString(),
            ])->all(),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function duplicateEnrollmentBlocker(Course $course): ?array
    {
        $duplicates = DB::table('enrollments as e')
            ->join('course_classes as c', 'c.id', '=', 'e.course_class_id')
            ->where('c.course_id', $course->id)
            ->where('e.status', EnrollmentStatus::Active->value)
            ->select('e.student_id')
            ->groupBy('e.student_id')
            ->havingRaw('COUNT(*) > 1')
            ->get();

        if ($duplicates->isEmpty()) {
            return null;
        }

        $details = DB::table('enrollments as e')
            ->join('course_classes as c', 'c.id', '=', 'e.course_class_id')
            ->join('students as s', 's.id', '=', 'e.student_id')
            ->where('c.course_id', $course->id)
            ->where('e.status', EnrollmentStatus::Active->value)
            ->whereIn('e.student_id', $duplicates->pluck('student_id'))
            ->orderBy('e.student_id')
            ->orderBy('c.id')
            ->get(['e.student_id', 's.name as student_name', 'c.id as class_id', 'c.name as class_name'])
            ->groupBy('student_id')
            ->map(fn (Collection $rows, int|string $studentId): array => [
                'student_id' => (int) $studentId,
                'student_name' => $rows->first()->student_name,
                'class_names' => $rows->pluck('class_name')->values()->all(),
            ])
            ->values()
            ->all();

        return [
            'type' => 'duplicate_enrollments',
            'label' => "有 {$duplicates->count()} 名学员在同课程多个班同时报名",
            'count' => $duplicates->count(),
            'href' => "/admin/courses/{$course->id}",
            'details' => $details,
        ];
    }

    /**
     * @param  Collection<int, CourseClass>  $classes
     * @param  Collection<int, object{course_class_id: int, student_id: int, enrolled_at: string|null}>  $enrollments
     * @return array<string, mixed>|null
     */
    protected function monthlyBlocker(Collection $classes, Collection $enrollments): ?array
    {
        $details = [];
        $students = Student::query()
            ->whereIn('id', $enrollments->pluck('student_id'))
            ->get()
            ->keyBy('id');

        foreach ($enrollments as $enrollment) {
            $class = $classes->firstWhere('id', (int) $enrollment->course_class_id);
            $student = $students->get((int) $enrollment->student_id);
            if ($class === null || $student === null) {
                continue;
            }

            $quote = $this->installments->monthlySettlementQuote($student, $class, false, true);

            foreach ($quote['blockers'] as $blocker) {
                $details[] = [
                    ...$blocker,
                    'student_id' => (int) $student->id,
                    'student_name' => $student->name,
                    'class_id' => (int) $class->id,
                    'class_name' => $class->name,
                ];
            }
        }

        if ($details === []) {
            return null;
        }

        return [
            'type' => 'monthly_unpaid',
            'label' => '有 '.count($details).' 项月缴未结清或计划缺期',
            'count' => count($details),
            'href' => '/admin/billing/payments/create?student_id='.$details[0]['student_id']
                .'&course_class_id='.$details[0]['class_id'].'&billing_mode=monthly_collect&course_finish=1',
            'details' => $details,
        ];
    }

    /**
     * @param  Collection<int, CourseClass>  $classes
     * @return array<string, mixed>|null
     */
    public function scheduleWarning(Collection $classes): ?array
    {
        $today = now()->toDateString();
        $attendedDates = $this->markedAttendanceIndex($classes->pluck('id')->map(fn ($id): int => (int) $id)->pipe(fn ($ids): array => array_values($ids->all())), '>=', $today);
        $details = [];

        foreach ($classes as $class) {
            foreach ($class->class_dates ?? [] as $date) {
                if ($date < $today || isset($attendedDates[$class->id.'|'.$date])) {
                    continue;
                }

                $details[] = [
                    'class_id' => (int) $class->id,
                    'class_name' => $class->name,
                    'date' => $date,
                ];
            }
        }

        if ($details === []) {
            return null;
        }

        return [
            'type' => 'unfinished_schedule',
            'label' => '将作废 '.count($details).' 节当天未上课或未来课表',
            'count' => count($details),
            'details' => $details,
        ];
    }

    /**
     * @param  Collection<int, CourseClass>  $classes
     * @param  Collection<int, object{course_class_id: int, student_id: int, enrolled_at: string|null}>  $activeEnrollments
     * @return array<string, mixed>|null
     */
    public function historicalDebtWarning(Course $course, Collection $classes, Collection $activeEnrollments): ?array
    {
        $activeStudentIds = $activeEnrollments->pluck('student_id')->map(fn ($id): int => (int) $id)->all();
        $historicalEnrollments = DB::table('enrollments')
            ->whereIn('course_class_id', $classes->pluck('id'))
            ->whereIn('status', [EnrollmentStatus::Dropped->value, EnrollmentStatus::Finished->value])
            ->when($activeStudentIds !== [], fn ($query) => $query->whereNotIn('student_id', $activeStudentIds))
            ->orderByDesc('id')
            ->get()
            ->unique('student_id');
        $studentIds = $historicalEnrollments->pluck('student_id')->all();

        if ($studentIds === []) {
            return null;
        }

        $credits = DB::table('student_course_credits')
            ->where('course_id', $course->id)
            ->whereIn('student_id', $studentIds)
            ->where('lesson_credit', '<', 0)
            ->get();
        $studentNames = Student::query()->whereIn('id', $studentIds)->pluck('name', 'id');

        $details = [];
        foreach ($credits as $credit) {
            $enrollment = $historicalEnrollments->firstWhere('student_id', $credit->student_id);
            $class = $classes->firstWhere('id', (int) $enrollment->course_class_id);
            $lessons = abs((int) $credit->lesson_credit);

            $details[] = [
                'student_id' => (int) $credit->student_id,
                'student_name' => $studentNames[$credit->student_id] ?? null,
                'class_id' => $class?->id,
                'class_name' => $class?->name,
                'lessons' => $lessons,
                'amount' => Money::multiply($lessons, (float) $course->lesson_price),
            ];
        }

        if ($details === []) {
            return null;
        }

        return [
            'type' => 'historical_debt',
            'label' => '有 '.count($details).' 名历史报名学员仍有未结欠款',
            'count' => count($details),
            'details' => $details,
        ];
    }

    /**
     * 报名日是否覆盖该日期（enrolled_at 为空视为从头在读）。
     */
    protected function isEnrolledOnDate(?string $enrolledAt, string $date): bool
    {
        return $enrolledAt === null || substr($enrolledAt, 0, 10) <= $date;
    }
}
