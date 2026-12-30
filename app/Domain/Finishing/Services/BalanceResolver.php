<?php

namespace App\Domain\Finishing\Services;

use App\Domain\Billing\Services\CreditLedgerService;
use App\Domain\Finishing\Models\CourseFinishBalance;
use App\Domain\Scheduling\Models\CourseClass;
use App\Domain\Student\Models\Student;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * 结课剩余权益快照（老仓 CourseFinishService::balanceRow 拆出，
 * 课程结课与班级结课共用）：余额 ≡ lot 汇总守卫 + 现金/非现金拆分。
 */
class BalanceResolver
{
    public function __construct(protected CreditLedgerService $credits) {}

    /**
     * 按当前流水生成一份结课余额快照。
     *
     * @return array{student: Student, class: CourseClass, lessons: int, cash_lessons: int, noncash_lessons: int, cash_amount: float, source_snapshot: list<array<string, mixed>>}
     */
    public function balanceRow(Student $student, CourseClass $class, int $courseId, int $balance, bool $lockForUpdate = false): array
    {
        $lots = $this->credits->remainingCreditLots($student, $courseId, $lockForUpdate);
        $lotLessons = array_sum(array_column($lots, 'remaining'));

        if ($lotLessons !== $balance) {
            throw new \InvalidArgumentException("学员【{$student->name}】余额来源无法完整核对，已取消结课");
        }

        $cashLessons = array_sum(array_column(
            array_filter($lots, fn (array $lot): bool => $lot['source_kind'] === 'cash'),
            'remaining',
        ));

        return [
            'student' => $student,
            'class' => $class,
            'lessons' => $balance,
            'cash_lessons' => $cashLessons,
            'noncash_lessons' => $balance - $cashLessons,
            'cash_amount' => round((float) array_sum(array_column($lots, 'cash_amount')), 2),
            'source_snapshot' => $lots,
        ];
    }

    /**
     * 结课余额台账行（level 两级：course 课程结课 / class 班级结课）。
     *
     * @param  array{student: Student, class: CourseClass, lessons: int, cash_lessons: int, noncash_lessons: int, cash_amount: float, source_snapshot: list<array<string, mixed>>}  $row
     * @return array<string, mixed>
     */
    public function ledgerRow(int $reportId, int $courseId, array $row, string $level): array
    {
        return [
            'report_id' => $reportId,
            'course_id' => $courseId,
            'student_id' => $row['student']->id,
            'class_id' => $row['class']->id,
            'lessons' => $row['lessons'],
            'cash_lessons' => $row['cash_lessons'],
            'noncash_lessons' => $row['noncash_lessons'],
            'cash_amount' => $row['cash_amount'],
            'source_snapshot' => $row['source_snapshot'],
            'status' => CourseFinishBalance::STATUS_PENDING,
            'level' => $level,
        ];
    }

    /**
     * 写入/更新一条 pending 结课余额（两级权益的唯一写入口）：
     * 该学员在本课程已有 pending 行时累加更新（滚动开班场景——班级结课后
     * 再报名同课程再结课），否则新建。「一课一人至多一条 pending」应用层保证。
     *
     * @param  array{student: Student, class: CourseClass, lessons: int, cash_lessons: int, noncash_lessons: int, cash_amount: float, source_snapshot: list<array<string, mixed>>}  $row
     */
    public function upsertPending(int $reportId, int $courseId, array $row, string $level): CourseFinishBalance
    {
        $studentId = (int) $row['student']->id;

        $existing = CourseFinishBalance::query()
            ->where('course_id', $courseId)
            ->where('student_id', $studentId)
            ->where('status', CourseFinishBalance::STATUS_PENDING)
            ->lockForUpdate()
            ->first();

        $attributes = [
            'lessons' => $row['lessons'],
            'cash_lessons' => $row['cash_lessons'],
            'noncash_lessons' => $row['noncash_lessons'],
            'cash_amount' => $row['cash_amount'],
            'source_snapshot' => $row['source_snapshot'],
        ];

        if ($existing !== null) {
            $existing->update($attributes);

            return $existing;
        }

        return CourseFinishBalance::query()->create(
            $this->ledgerRow($reportId, $courseId, $row, $level),
        );
    }

    /**
     * 本期已单人结课/退班且仍有正余额的学员：只补录余额台账，不进入本次结算汇总。
     * 已有台账（无论是否已处置）均跳过，避免覆盖历史处置记录或触发一课一人唯一约束。
     *
     * @param  Collection<int, CourseClass>  $classes
     * @param  Collection<int, object{course_class_id: int, student_id: int, enrolled_at: string|null}>  $activeEnrollments
     * @return list<array{student: Student, class: CourseClass, lessons: int, cash_lessons: int, noncash_lessons: int, cash_amount: float, source_snapshot: list<array<string, mixed>>}>
     */
    public function preFinishedBalanceRows(int $courseId, Collection $classes, Collection $activeEnrollments, bool $lockForUpdate = false): array
    {
        $activeStudentIds = $activeEnrollments->pluck('student_id')->map(fn ($id): int => (int) $id)->all();
        $enrollments = DB::table('enrollments')
            ->whereIn('course_class_id', $classes->pluck('id'))
            ->whereIn('status', ['dropped', 'finished'])
            ->when($activeStudentIds !== [], fn ($query) => $query->whereNotIn('student_id', $activeStudentIds))
            ->orderByDesc('id')
            ->get()
            ->unique('student_id');

        if ($enrollments->isEmpty()) {
            return [];
        }

        $studentIds = $enrollments->pluck('student_id')->map(fn ($id): int => (int) $id)->all();
        $existingStudentIds = CourseFinishBalance::query()
            ->where('course_id', $courseId)
            ->whereIn('student_id', $studentIds)
            ->pluck('student_id')
            ->map(fn ($id): int => (int) $id)
            ->all();
        $students = Student::query()->whereIn('id', $studentIds)->get()->keyBy('id');
        $rows = [];

        foreach ($enrollments as $enrollment) {
            $studentId = (int) $enrollment->student_id;

            if (in_array($studentId, $existingStudentIds, true)) {
                continue;
            }

            $student = $students->get($studentId);
            $class = $classes->firstWhere('id', (int) $enrollment->course_class_id);

            if (! $student || ! $class) {
                continue;
            }

            $balance = $this->credits->balanceFor($student->id, $courseId);

            if ($balance <= 0) {
                continue;
            }

            $rows[] = $this->balanceRow($student, $class, $courseId, $balance, $lockForUpdate);
        }

        return $rows;
    }

    /**
     * @param  list<array{student: Student, class: CourseClass, lessons: int, cash_lessons: int, noncash_lessons: int, cash_amount: float}>  $rows
     * @return list<array<string, mixed>>
     */
    public function rowDetails(array $rows): array
    {
        return array_map(
            static fn (array $row): array => [
                'student_id' => (int) $row['student']->id,
                'student_name' => $row['student']->name,
                'class_id' => (int) $row['class']->id,
                'class_name' => $row['class']->name,
                'lessons' => $row['lessons'],
                'cash_lessons' => $row['cash_lessons'],
                'noncash_lessons' => $row['noncash_lessons'],
                'cash_amount' => $row['cash_amount'],
            ],
            $rows,
        );
    }
}
