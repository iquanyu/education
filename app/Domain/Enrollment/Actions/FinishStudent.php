<?php

namespace App\Domain\Enrollment\Actions;

use App\Domain\Attendance\Data\MakeupStatus;
use App\Domain\Attendance\Models\AttendanceRecord;
use App\Domain\Attendance\Models\MakeupClass;
use App\Domain\Billing\Services\CreditLedgerService;
use App\Domain\Billing\Services\Installments\InstallmentService;
use App\Domain\Billing\Services\PaymentService;
use App\Domain\Catalog\Models\Course;
use App\Domain\Enrollment\Data\EnrollmentStatus;
use App\Domain\Enrollment\Models\Enrollment;
use App\Domain\Finishing\Models\StudentFinishReport;
use App\Domain\Operations\Models\OperationLog;
use App\Domain\Operations\Services\OperationLogService;
use App\Domain\Student\Models\Student;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * 学员结课动作（《状态变更操作方案》§2 移植；2026-12-25 拍板：新仓无
 * students.status，档案态由 StudentTagResolver 快照推导）。
 *
 * 四硬阻断：月缴未清（requireCurrentMonthPaid）/ 普通欠课 / 多班异常 /
 * 待补课。三提示：历史漏点名 / 历史报名欠款 / 正余额保留（确认口径）。
 * 不代收（先清账再结课）；余额仅保留——不生成 CourseFinishBalance。
 *
 * finish 单事务：锁学员重跑 preflight → 逐 active 报名 settleAndFinish
 * （carry + requireCurrentMonthPaid）→ 不可变快照 + 操作日志。
 */
class FinishStudent
{
    public function __construct(
        protected PaymentService $payments,
        protected InstallmentService $installments,
        protected CreditLedgerService $credits,
    ) {}

    /**
     * @return array{blocked: bool, blockers: list<array<string, mixed>>, warnings: list<array<string, mixed>>, balances: list<array<string, mixed>>}
     */
    public function preflight(Student $student): array
    {
        if (StudentFinishReport::query()->where('student_id', $student->id)->exists()) {
            throw new InvalidArgumentException('该学员已结课，不能重复执行');
        }

        /** @var Collection<int, Enrollment> $enrollments */
        $enrollments = Enrollment::query()
            ->where('student_id', $student->id)
            ->where('status', EnrollmentStatus::Active->value)
            ->with('courseClass.course:id,name,lesson_price')
            ->orderBy('id')
            ->get();

        $blockers = array_values(array_filter([
            $this->monthlyUnpaidBlocker($student, $enrollments),
            $this->negativeBalanceBlocker($student, $enrollments),
            $this->duplicateCourseBlocker($enrollments),
            $this->pendingMakeupBlocker($student),
        ]));

        $warnings = array_values(array_filter([
            $this->unmarkedAttendanceWarning($student, $enrollments),
            $this->historicalDebtWarning($student),
        ]));

        $balances = $this->balanceRows($student);

        if ($balances !== []) {
            $kept = array_sum(array_map(fn (array $row): int => (int) $row['lessons'], $balances));
            $cash = Money::round((float) array_sum(array_column($balances, 'cash_amount')));
            $warnings[] = [
                'type' => 'positive_balance_kept',
                'label' => "有 {$kept} 节正余额将保留在课次账（现金权益 ¥{$cash}，如需退费请先结课对应课程再走台账）",
                'count' => count($balances),
                'details' => $balances,
            ];
        }

        return [
            'blocked' => $blockers !== [],
            'blockers' => $blockers,
            'warnings' => $warnings,
            'balances' => $balances,
        ];
    }

    /**
     * 执行学员结课（幂等：已有快照按成功返回）。
     */
    /**
     * @param  list<array<string, mixed>>  $warningsConfirmed
     */
    public function finish(Student $student, User $actor, array $warningsConfirmed = [], ?string $remark = null): StudentFinishReport
    {
        $existing = StudentFinishReport::query()->where('student_id', $student->id)->first();

        if ($existing !== null) {
            return $existing;
        }

        return DB::transaction(function () use ($student, $actor, $warningsConfirmed, $remark): StudentFinishReport {
            $locked = Student::query()->whereKey($student->id)->lockForUpdate()->firstOrFail();

            $existing = StudentFinishReport::query()->where('student_id', $locked->id)->first();

            if ($existing !== null) {
                return $existing;
            }

            $preflight = $this->preflight($locked);

            if ($preflight['blocked']) {
                throw new InvalidArgumentException($preflight['blockers'][0]['label'].'，请先处理');
            }

            /** @var Collection<int, Enrollment> $enrollments */
            $enrollments = Enrollment::query()
                ->where('student_id', $locked->id)
                ->where('status', EnrollmentStatus::Active->value)
                ->with('courseClass.course:id,name')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $settlementRows = [];
            $collectedTotal = 0.0;

            foreach ($enrollments as $enrollment) {
                $class = $enrollment->courseClass;
                $payment = $this->payments->settleAndFinish($locked, $class, $actor, 'carry', true, false);
                $collected = $payment !== null ? Money::round((float) $payment->final_amount) : 0.0;
                $collectedTotal = Money::add($collectedTotal, $collected);

                $settlementRows[] = [
                    'enrollment_id' => (int) $enrollment->id,
                    'class_id' => (int) $class->id,
                    'class_name' => $class->name,
                    'course_name' => $enrollment->courseClass->course?->name,
                    'billing_mode' => $payment?->billing_mode?->value,
                    'collected_amount' => $collected,
                ];
            }

            $balances = $this->balanceRows($locked);

            $report = StudentFinishReport::query()->create([
                'student_id' => $locked->id,
                'finished_at' => now(),
                'finished_by' => $actor->id,
                'enrollments_snapshot' => $settlementRows,
                'balances_snapshot' => $balances,
                'warnings_confirmed' => $warningsConfirmed !== [] ? $warningsConfirmed : null,
                'remark' => $remark,
            ]);

            OperationLogService::logCreate(
                OperationLog::MODULE_STUDENT,
                "学员结课：{$locked->name}；结算报名 ".count($settlementRows).' 条，收款 ¥'.$collectedTotal.'，保留余额 '.array_sum(array_column($balances, 'lessons')).' 节',
                $report,
                ['student_id' => $locked->id],
            );

            return $report;
        });
    }

    /**
     * 月缴未清（含当月）/ 计划缺期：跨全部在读报名，比单人结算更严的口径。
     *
     * @param  Collection<int, Enrollment>  $enrollments
     */
    /**
     * @return array<string, mixed>|null
     */
    /**
     * @param  Collection<int, Enrollment>  $enrollments
     * @return array<string, mixed>|null
     */
    protected function monthlyUnpaidBlocker(Student $student, Collection $enrollments): ?array
    {
        $details = [];

        foreach ($enrollments as $enrollment) {
            $class = $enrollment->courseClass;

            if ($class === null || $class->course === null) {
                continue;
            }

            $quote = $this->installments->monthlySettlementQuote($student, $class, false, true);

            foreach ($quote['blockers'] as $blocker) {
                $details[] = [
                    ...$blocker,
                    'class_id' => (int) $class->id,
                    'class_name' => $class->name,
                    'course_name' => $class->course->name,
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
            'href' => '/admin/billing/payments/create?student_id='.$student->id
                .'&course_class_id='.$details[0]['class_id'].'&billing_mode=monthly_collect&student_finish=1',
            'details' => $details,
        ];
    }

    /**
     * 普通欠课：任一在读报名所属课程本课负余额（执行动作不代收）。
     *
     * @param  Collection<int, Enrollment>  $enrollments
     */
    /**
     * @return array<string, mixed>|null
     */
    /**
     * @param  Collection<int, Enrollment>  $enrollments
     * @return array<string, mixed>|null
     */
    protected function negativeBalanceBlocker(Student $student, Collection $enrollments): ?array
    {
        $details = [];

        foreach ($enrollments as $enrollment) {
            $class = $enrollment->courseClass;
            $course = $class?->course;

            if ($class === null || $course === null) {
                continue;
            }

            $balance = $this->credits->balanceFor($student->id, (int) $course->id);

            if ($balance >= 0) {
                continue;
            }

            $details[] = [
                'course_id' => (int) $course->id,
                'course_name' => $course->name,
                'class_name' => $class->name,
                'lessons' => abs($balance),
                'amount' => Money::multiply(abs($balance), (float) $course->lesson_price),
            ];
        }

        if ($details === []) {
            return null;
        }

        return [
            'type' => 'negative_balance',
            'label' => '有 '.count($details).' 门在读课程存在欠课，请先缴费结清',
            'count' => count($details),
            'details' => $details,
        ];
    }

    /**
     * 多班异常：同一课程多个班同时 active。
     *
     * @param  Collection<int, Enrollment>  $enrollments
     */
    /**
     * @return array<string, mixed>|null
     */
    /**
     * @param  Collection<int, Enrollment>  $enrollments
     * @return array<string, mixed>|null
     */
    protected function duplicateCourseBlocker(Collection $enrollments): ?array
    {
        $byCourse = [];

        foreach ($enrollments as $enrollment) {
            $courseId = $enrollment->courseClass?->course_id;

            if ($courseId !== null) {
                $byCourse[(int) $courseId][] = $enrollment->courseClass->name;
            }
        }

        $duplicates = array_filter($byCourse, fn (array $names): bool => count($names) > 1);

        if ($duplicates === []) {
            return null;
        }

        $courseIds = array_map(fn (int $id): int => $id, array_keys($duplicates));
        $courseNames = Course::query()->whereIn('id', $courseIds)->pluck('name', 'id');

        return [
            'type' => 'duplicate_enrollments',
            'label' => '有 '.count($duplicates).' 门课程存在多班同时报名',
            'count' => count($duplicates),
            'details' => array_map(fn (int $courseId): array => [
                'course_name' => $courseNames[$courseId] ?? '#'.$courseId,
                'class_names' => $duplicates[$courseId],
            ], $courseIds),
        ];
    }

    /**
     * 待完成补课：pending 且学员为原班或补课班学员。
     */
    /**
     * @return array<string, mixed>|null
     */
    protected function pendingMakeupBlocker(Student $student): ?array
    {
        $pending = MakeupClass::query()
            ->with(['originalClass:id,name', 'makeupClass:id,name'])
            ->where('status', MakeupStatus::Pending->value)
            ->where('student_id', $student->id)
            ->orderBy('id')
            ->get();

        if ($pending->isEmpty()) {
            return null;
        }

        return [
            'type' => 'pending_makeups',
            'label' => "有 {$pending->count()} 条待完成补课",
            'count' => $pending->count(),
            'details' => $pending->map(fn (MakeupClass $makeup): array => [
                'id' => (int) $makeup->id,
                'original_class' => $makeup->originalClass?->name,
                'makeup_class' => $makeup->makeupClass?->name,
                'makeup_date' => $makeup->makeup_date->toDateString(),
            ])->all(),
        ];
    }

    /**
     * 历史漏点名：在读班级中该学员已过日期未点名的记录。
     *
     * @param  Collection<int, Enrollment>  $enrollments
     */
    /**
     * @return array<string, mixed>|null
     */
    /**
     * @param  Collection<int, Enrollment>  $enrollments
     * @return array<string, mixed>|null
     */
    protected function unmarkedAttendanceWarning(Student $student, Collection $enrollments): ?array
    {
        $today = now()->toDateString();
        $marked = AttendanceRecord::query()
            ->where('student_id', $student->id)
            ->whereDate('class_date', '<=', $today)
            ->pluck('class_date')
            ->map(fn ($date): string => substr((string) $date, 0, 10))
            ->flip();
        $details = [];

        foreach ($enrollments as $enrollment) {
            $class = $enrollment->courseClass;

            if ($class === null) {
                continue;
            }

            $enrolledAt = $enrollment->enrolled_at?->toDateString();

            foreach ($class->class_dates ?? [] as $date) {
                if ($date > $today || ($enrolledAt !== null && $date < $enrolledAt)) {
                    continue;
                }

                // 今日零标记不算漏点名（尚未上课）
                if ($date === $today && AttendanceRecord::query()
                    ->where('course_class_id', $class->id)
                    ->whereDate('class_date', $today)
                    ->doesntExist()) {
                    continue;
                }

                if ($marked->has($date)) {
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
            'type' => 'unmarked_attendance',
            'label' => '有 '.count($details).' 节已上课未点名（结课后不可再补点名）',
            'count' => count($details),
            'details' => $details,
        ];
    }

    /**
     * 历史报名（dropped/finished）欠款：单列提示，不阻断不追收。
     */
    /**
     * @return array<string, mixed>|null
     */
    protected function historicalDebtWarning(Student $student): ?array
    {
        /** @var Collection<int, object{course_id: int, course_name: string, lesson_price: string}> $rows */
        $rows = Enrollment::query()
            ->join('course_classes', 'course_classes.id', '=', 'enrollments.course_class_id')
            ->join('courses', 'courses.id', '=', 'course_classes.course_id')
            ->where('enrollments.student_id', $student->id)
            ->whereIn('enrollments.status', [EnrollmentStatus::Dropped->value, EnrollmentStatus::Finished->value])
            ->toBase()
            ->get(['courses.id as course_id', 'courses.name as course_name', 'courses.lesson_price as lesson_price']);

        if ($rows->isEmpty()) {
            return null;
        }

        $details = [];

        foreach ($rows as $row) {
            $balance = $this->credits->balanceFor($student->id, (int) $row->course_id);

            if ($balance >= 0) {
                continue;
            }

            $details[] = [
                'course_id' => (int) $row->course_id,
                'course_name' => $row->course_name,
                'lessons' => abs($balance),
                'amount' => Money::multiply(abs($balance), (float) $row->lesson_price),
            ];
        }

        if ($details === []) {
            return null;
        }

        return [
            'type' => 'historical_debt',
            'label' => '有 '.count($details).' 门历史报名课程仍有欠款（结课不追收）',
            'count' => count($details),
            'details' => $details,
        ];
    }

    /**
     * 逐课程正余额（保留口径：课次/现金非现金构成/可退现金参考）。
     *
     * @return list<array<string, mixed>>
     */
    protected function balanceRows(Student $student): array
    {
        $courseIds = $this->creditedCourseIds($student);

        if ($courseIds === []) {
            return [];
        }

        $courses = Course::query()->whereIn('id', $courseIds)->orderBy('id')->get(['id', 'name', 'lesson_price']);
        $rows = [];

        foreach ($courseIds as $courseId) {
            $balance = $this->credits->balanceFor($student->id, $courseId);

            if ($balance <= 0) {
                continue;
            }

            $lots = $this->credits->remainingCreditLots($student, $courseId);
            $cashLessons = (int) array_sum(array_column(
                array_filter($lots, fn (array $lot): bool => $lot['source_kind'] === 'cash'),
                'remaining',
            ));
            $course = $courses->firstWhere('id', $courseId);
            $rows[] = [
                'course_id' => $courseId,
                'course_name' => $course !== null ? $course->name : '#'.$courseId,
                'lessons' => $balance,
                'cash_lessons' => $cashLessons,
                'noncash_lessons' => $balance - $cashLessons,
                'cash_amount' => Money::round((float) array_sum(array_column($lots, 'cash_amount'))),
            ];
        }

        return $rows;
    }

    /**
     * 学员全部有课次账的课程 ID。
     *
     * @return list<int>
     */
    protected function creditedCourseIds(Student $student): array
    {
        $ids = DB::table('student_course_credits')
            ->where('student_id', $student->id)
            ->where('lesson_credit', '!=', 0)
            ->orderBy('course_id')
            ->pluck('course_id')
            ->map(fn ($id): int => (int) $id)
            ->all();

        return array_values($ids);
    }
}
