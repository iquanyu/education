<?php

namespace App\Domain\Scheduling\Actions;

use App\Domain\Billing\Data\InstallmentStatus;
use App\Domain\Billing\Models\Payment;
use App\Domain\Billing\Models\PaymentInstallment;
use App\Domain\Billing\Services\CreditLedgerService;
use App\Domain\Billing\Services\PaymentService;
use App\Domain\Catalog\Data\CourseStatus;
use App\Domain\Catalog\Models\Course;
use App\Domain\Finishing\Models\CourseFinishBalance;
use App\Domain\Finishing\Models\CourseFinishReport;
use App\Domain\Finishing\Services\BalanceResolver;
use App\Domain\Finishing\Services\FinishGuard;
use App\Domain\Operations\Models\OperationLog;
use App\Domain\Operations\Services\OperationLogService;
use App\Domain\Scheduling\Data\ClassStatus;
use App\Domain\Scheduling\Models\CourseClass;
use App\Domain\Student\Models\Student;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * 班级结课（2026-12-30 拍板：滚动开班场景单班清算，与课程结课共用
 * FinishGuard/BalanceResolver，范围收窄到单班）。
 *
 * 单事务：锁班重跑 preflight → 本班全部 active 报名 settleAndFinish
 * （carry + requireCurrentMonthPaid + 不写 carry 流水）→ 本班课表截断保留
 * 已点名日期 → 关闭开放停课区间 → class 级结课剩余权益（level=class，
 * upsert pending）+ 冻结有效期 → 班级 finished（课程仍 active 可建新班）。
 * 只读防线：考勤/补课/报名/编辑在 ClassStatus::Finished 上全拒（既有守卫）。
 */
class FinishClass
{
    public function __construct(
        protected PaymentService $payments,
        protected FinishGuard $guard,
        protected BalanceResolver $balances,
        protected CreditLedgerService $credits,
    ) {}

    /**
     * @return array{blocked: bool, blockers: list<array<string, mixed>>, warnings: list<array<string, mixed>>, preview: array<string, mixed>}
     */
    public function preflight(CourseClass $class): array
    {
        $this->assertFinishable($class);

        $course = $class->course;
        $classes = collect([$class->load('course')]);
        $preflight = $this->guard->coursePreflight($course, $classes);

        $enrollments = $this->guard->activeEnrollments([(int) $class->id]);
        $preFinishedBalanceRows = $this->balances->preFinishedBalanceRows((int) $course->id, $classes, $enrollments);
        $preFinishedBalanceWarning = $preFinishedBalanceRows === [] ? null : [
            'type' => 'pre_finished_balance',
            'label' => '有 '.count($preFinishedBalanceRows).' 名本班已单人结课学员仍有正余额，将并入结课余额台账',
            'count' => count($preFinishedBalanceRows),
        ];

        return [
            'blocked' => $preflight['blocked'],
            'blockers' => $preflight['blockers'],
            'warnings' => array_values(array_filter([
                ...$preflight['warnings'],
                $preFinishedBalanceWarning,
            ])),
            'preview' => [
                'class_name' => $class->name,
                'settled_students' => $enrollments->count(),
                'voided_schedules' => count(collect($preflight['warnings'])->firstWhere('type', 'unfinished_schedule')['details'] ?? []),
                'pending_balance_students' => count($preFinishedBalanceRows) + $enrollments->count(),
            ],
        ];
    }

    public function finish(CourseClass $class, int $actorId): CourseFinishReport
    {
        return DB::transaction(function () use ($class, $actorId): CourseFinishReport {
            /** @var CourseClass $lockedClass */
            $lockedClass = CourseClass::query()->with('course')->whereKey($class->id)->lockForUpdate()->firstOrFail();
            $this->assertFinishable($lockedClass);

            $preflight = $this->preflight($lockedClass);

            if ($preflight['blocked']) {
                throw new InvalidArgumentException($preflight['blockers'][0]['label'].'，请先处理');
            }

            /** @var Course $course */
            $course = $lockedClass->course;
            $enrollments = $this->guard->activeEnrollments([(int) $lockedClass->id], true);
            $openInstallmentIds = PaymentInstallment::query()
                ->where('course_class_id', $lockedClass->id)
                ->whereIn('status', [InstallmentStatus::Pending->value, InstallmentStatus::Overdue->value])
                ->whereNull('cancelled_at')
                ->pluck('id')
                ->all();

            $studentDetails = [];
            $payments = [];
            $balanceRows = [];
            $students = Student::query()
                ->whereIn('id', $enrollments->pluck('student_id'))
                ->get();

            foreach ($enrollments as $enrollment) {
                $student = $students->firstWhere('id', (int) $enrollment->student_id)
                    ?? Student::query()->findOrFail((int) $enrollment->student_id);
                $payment = $this->payments->settleAndFinish($student, $lockedClass, null, 'carry', true, false);

                if ($payment !== null) {
                    $payments[] = $payment;
                }

                $balanceAfter = $this->credits->balanceFor($student->id, (int) $course->id);

                $studentDetails[] = [
                    'student_id' => (int) $student->id,
                    'student_name' => $student->name,
                    'payment_id' => $payment?->id,
                    'collected_amount' => $payment !== null ? Money::round((float) $payment->final_amount) : 0.0,
                    'carried_lessons' => max(0, $balanceAfter),
                ];

                if ($balanceAfter <= 0) {
                    continue;
                }

                $balanceRows[] = $this->balances->balanceRow($student, $lockedClass, (int) $course->id, $balanceAfter, true);
            }

            // 本班已单人结课/退班学员：正余额并入台账（不进本次结算汇总）
            $preFinishedBalanceRows = $this->balances->preFinishedBalanceRows((int) $course->id, collect([$lockedClass]), $enrollments, true);

            $this->truncateSchedule($lockedClass);
            $this->closeOpenSuspension($lockedClass, $actorId);

            $canceledInstallments = PaymentInstallment::query()
                ->whereIn('id', $openInstallmentIds)
                ->where('status', InstallmentStatus::Cancelled->value)
                ->count();
            $debtSettlementAmount = Money::round(collect($payments)
                ->filter(fn (Payment $payment): bool => $payment->billing_mode->value !== 'monthly')
                ->sum('final_amount'));
            $finalMonthlyAmount = Money::round(collect($payments)
                ->filter(fn (Payment $payment): bool => $payment->billing_mode->value === 'monthly')
                ->sum('final_amount'));
            $carriedLessons = array_sum(array_column($balanceRows, 'lessons'));

            $report = CourseFinishReport::query()->create([
                'course_id' => $course->id,
                'class_id' => $lockedClass->id,
                'finished_at' => now(),
                'finished_by' => $actorId,
                'class_count' => 1,
                'settled_students' => count($studentDetails),
                'debt_settlement_amount' => $debtSettlementAmount,
                'final_monthly_amount' => $finalMonthlyAmount,
                'collected_amount' => Money::add($debtSettlementAmount, $finalMonthlyAmount),
                'carried_lessons' => $carriedLessons,
                'canceled_installments' => $canceledInstallments,
                'voided_schedules' => count(collect($preflight['warnings'])->firstWhere('type', 'unfinished_schedule')['details'] ?? []),
                'balance_students' => count($balanceRows),
                'balance_lessons' => $carriedLessons,
                'balance_cash_lessons' => array_sum(array_column($balanceRows, 'cash_lessons')),
                'balance_noncash_lessons' => array_sum(array_column($balanceRows, 'noncash_lessons')),
                'balance_cash_amount' => Money::round(array_sum(array_column($balanceRows, 'cash_amount'))),
                'stats' => [
                    'students' => $studentDetails,
                    'pre_finished_balances' => $this->balances->rowDetails($preFinishedBalanceRows),
                ],
            ]);

            foreach (array_merge($balanceRows, $preFinishedBalanceRows) as $row) {
                $this->balances->upsertPending($report->id, (int) $course->id, $row, CourseFinishBalance::LEVEL_CLASS);
                $this->credits->freezeCreditLotExpiry($row['source_snapshot']);
            }

            $lockedClass->forceFill(['status' => ClassStatus::Finished->value])->save();

            OperationLogService::logCreate(
                OperationLog::MODULE_CLASS,
                "班级结课：{$lockedClass->name}；结算 {$report->settled_students} 人，收款 ¥{$report->collected_amount}，结转 {$report->carried_lessons} 节（课程保持开课中）",
                $report,
                ['class_id' => $lockedClass->id, 'status' => ClassStatus::Finished->value],
            );

            return $report;
        });
    }

    /**
     * 课表截断：保留已点名日期，作废当日未上与未来课表（仅本班）。
     */
    protected function truncateSchedule(CourseClass $class): void
    {
        $today = now()->toDateString();
        $attended = DB::table('attendance_records')
            ->where('course_class_id', $class->id)
            ->whereDate('class_date', '>=', $today)
            ->distinct()
            ->pluck('class_date')
            ->map(fn ($date): string => substr((string) $date, 0, 10))
            ->flip();

        $remainingDates = array_values(array_filter(
            $class->class_dates ?? [],
            fn (string $date): bool => $date < $today || $attended->has($date),
        ));

        $class->forceFill([
            'class_dates' => $remainingDates,
            'excluded_dates' => [],
        ])->save();
    }

    /**
     * 结课前关闭开放停课区间（与 ResumeClass 关区间同口径：ended_on = 前一天）。
     */
    protected function closeOpenSuspension(CourseClass $class, int $actorId): void
    {
        $class->suspensions()->open()->update([
            'ended_on' => now()->toDateString(),
            'resumed_by' => $actorId,
        ]);
    }

    /**
     * 班级可结课前提：课程 active + 班级 active + 无既有班级结课报告。
     */
    protected function assertFinishable(CourseClass $class): void
    {
        if ($class->status === ClassStatus::Finished) {
            throw new InvalidArgumentException('该班级已结课，不能重复执行');
        }

        $courseStatus = $class->relationLoaded('course')
            ? $class->course->status
            : Course::query()->whereKey($class->course_id)->value('status');

        if ($courseStatus === CourseStatus::Finished) {
            throw new InvalidArgumentException('课程已整体结课，无需再执行班级结课');
        }

        if ($class->finishReport()->exists()) {
            throw new InvalidArgumentException('该班级已结课，不能重复执行');
        }
    }
}
