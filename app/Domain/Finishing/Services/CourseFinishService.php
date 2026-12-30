<?php

namespace App\Domain\Finishing\Services;

use App\Domain\Attendance\Data\MakeupStatus;
use App\Domain\Attendance\Models\MakeupClass;
use App\Domain\Billing\Data\InstallmentStatus;
use App\Domain\Billing\Models\Payment;
use App\Domain\Billing\Models\PaymentInstallment;
use App\Domain\Billing\Services\CreditLedgerService;
use App\Domain\Billing\Services\FinancialStatsService;
use App\Domain\Billing\Services\Installments\InstallmentService;
use App\Domain\Billing\Services\PaymentService;
use App\Domain\Billing\Services\QuotingService;
use App\Domain\Catalog\Data\CourseStatus;
use App\Domain\Catalog\Models\Course;
use App\Domain\Finishing\Models\CourseFinishBalance;
use App\Domain\Finishing\Models\CourseFinishReport;
use App\Domain\Operations\Models\OperationLog;
use App\Domain\Operations\Services\OperationLogService;
use App\Domain\Scheduling\Data\ClassStatus;
use App\Domain\Scheduling\Models\CourseClass;
use App\Domain\Student\Models\Student;
use App\Support\Money;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * 课程结课编排（老仓 CourseFinishService 移植；四硬阻断/两提示在
 * FinishGuard，余额快照在 BalanceResolver——班级结课（切片 8）共用）。
 *
 * finish 单事务：锁课重跑 preflight → 逐 active 报名 settleAndFinish
 * （carry + requireCurrentMonthPaid + 不写 carry 流水）→ 课表截断保留
 * 已点名日期 → 不可变报告 → 余额台账行 + 冻结有效期 → course finished。
 */
class CourseFinishService
{
    public function __construct(
        protected PaymentService $payments,
        protected InstallmentService $installments,
        protected CreditLedgerService $credits,
        protected QuotingService $quotes,
        protected FinishGuard $guard,
        protected BalanceResolver $balances,
    ) {}

    /**
     * @return array{blocked: bool, blockers: list<array<string, mixed>>, warnings: list<array<string, mixed>>, preview: array<string, mixed>}
     */
    public function preflight(Course $course): array
    {
        if ($course->status === CourseStatus::Finished) {
            throw new InvalidArgumentException('该课程已结课，不能重复执行');
        }

        $classes = $course->classes()->with('course')->orderBy('id')->get();
        $preflight = $this->guard->coursePreflight($course, $classes);

        // pre_finished_balance 预告 + preview（读侧，不锁）
        $enrollments = $this->guard->activeEnrollments($classes->pluck('id')->map(fn ($id): int => (int) $id)->pipe(fn ($ids): array => array_values($ids->all())));
        $preFinishedBalanceRows = $this->balances->preFinishedBalanceRows((int) $course->id, $classes, $enrollments);
        $preFinishedBalanceWarning = $preFinishedBalanceRows === [] ? null : [
            'type' => 'pre_finished_balance',
            'label' => '有 '.count($preFinishedBalanceRows).' 名本期已单人结课学员仍有正余额，将补录结课余额台账',
            'count' => count($preFinishedBalanceRows),
            'details' => $this->balances->rowDetails($preFinishedBalanceRows),
        ];

        $historicalDebtWarning = collect($preflight['warnings'])->firstWhere('type', 'historical_debt');

        return [
            'blocked' => $preflight['blocked'],
            'blockers' => $preflight['blockers'],
            'warnings' => array_values(array_filter([
                ...$preflight['warnings'],
                $preFinishedBalanceWarning,
            ])),
            'preview' => $this->preview($course, $classes, $enrollments, $historicalDebtWarning, $preFinishedBalanceRows),
        ];
    }

    public function finish(Course $course, int $actorId): CourseFinishReport
    {
        return DB::transaction(function () use ($course, $actorId): CourseFinishReport {
            /** @var Course $lockedCourse */
            $lockedCourse = Course::query()->whereKey($course->id)->lockForUpdate()->firstOrFail();

            if ($lockedCourse->status !== CourseStatus::Active) {
                throw new InvalidArgumentException('当前课程状态不允许结课');
            }

            $preflight = $this->preflight($lockedCourse);

            if ($preflight['blocked']) {
                $first = $preflight['blockers'][0];
                throw new InvalidArgumentException($first['label'].'，请先处理');
            }

            $classes = $lockedCourse->classes()->with('course')->orderBy('id')->lockForUpdate()->get();
            $classIds = $classes->pluck('id')->map(fn ($id): int => (int) $id)->pipe(fn ($ids): array => array_values($ids->all()));
            $enrollments = $this->guard->activeEnrollments($classIds, true);
            $openInstallmentIds = PaymentInstallment::query()
                ->whereIn('course_class_id', $classIds)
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
                $class = $classes->firstWhere('id', (int) $enrollment->course_class_id);
                $student = $students->firstWhere('id', (int) $enrollment->student_id)
                    ?? Student::query()->findOrFail((int) $enrollment->student_id);
                $balanceBefore = $this->credits->balanceFor($student->id, (int) $lockedCourse->id);
                $payment = $this->payments->settleAndFinish($student, $class, null, 'carry', true, false);
                $balanceAfter = $this->credits->balanceFor($student->id, (int) $lockedCourse->id);

                if ($payment !== null) {
                    $payments[] = $payment;
                }

                $studentDetails[] = [
                    'student_id' => (int) $student->id,
                    'student_name' => $student->name,
                    'class_id' => (int) $class->id,
                    'class_name' => $class->name,
                    'balance_before' => $balanceBefore,
                    'balance_after' => $balanceAfter,
                    'payment_id' => $payment?->id,
                    'collected_amount' => $payment !== null ? Money::round((float) $payment->final_amount) : 0.0,
                    'billing_mode' => $payment?->billing_mode->value,
                    'carried_lessons' => max(0, $balanceAfter),
                ];

                if ($balanceAfter <= 0) {
                    continue;
                }

                $balanceRows[] = $this->balances->balanceRow($student, $class, (int) $lockedCourse->id, $balanceAfter, true);
            }

            // 本期已单人结课/退班学员不参与本次收款与结算汇总，但正余额仍需补录台账
            $preFinishedBalanceRows = $this->balances->preFinishedBalanceRows((int) $lockedCourse->id, $classes, $enrollments, true);

            $schedule = collect($preflight['warnings'])->firstWhere('type', 'unfinished_schedule');
            $voidedDetails = $schedule['details'] ?? [];
            $this->truncateSchedules($classes, $voidedDetails);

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
            $cashLessons = array_sum(array_column($balanceRows, 'cash_lessons'));
            $noncashLessons = array_sum(array_column($balanceRows, 'noncash_lessons'));
            $cashAmount = Money::round(array_sum(array_column($balanceRows, 'cash_amount')));
            $historical = collect($preflight['warnings'])->firstWhere('type', 'historical_debt');
            $historicalDetails = $historical['details'] ?? [];
            $completedMakeups = $classIds === [] ? 0 : MakeupClass::query()
                ->where('status', MakeupStatus::Completed->value)
                ->where(function ($query) use ($classIds): void {
                    $query->whereIn('original_class_id', $classIds)
                        ->orWhereIn('makeup_class_id', $classIds);
                })
                ->count();

            $report = CourseFinishReport::query()->create([
                'course_id' => $lockedCourse->id,
                'finished_at' => now(),
                'finished_by' => $actorId,
                'class_count' => $classes->count(),
                'settled_students' => count($studentDetails),
                'debt_settlement_amount' => $debtSettlementAmount,
                'final_monthly_amount' => $finalMonthlyAmount,
                'collected_amount' => Money::add($debtSettlementAmount, $finalMonthlyAmount),
                'carried_lessons' => $carriedLessons,
                'canceled_installments' => $canceledInstallments,
                'voided_schedules' => count($voidedDetails),
                'completed_makeups' => $completedMakeups,
                'historical_debt_students' => count($historicalDetails),
                'historical_debt_lessons' => array_sum(array_column($historicalDetails, 'lessons')),
                'historical_debt_amount' => array_sum(array_column($historicalDetails, 'amount')),
                'balance_students' => count($balanceRows),
                'balance_lessons' => $carriedLessons,
                'balance_cash_lessons' => $cashLessons,
                'balance_noncash_lessons' => $noncashLessons,
                'balance_cash_amount' => $cashAmount,
                'stats' => [
                    'students' => $studentDetails,
                    'voided_schedules' => $voidedDetails,
                    'historical_debt' => $historicalDetails,
                    'pre_finished_balances' => $this->balances->rowDetails($preFinishedBalanceRows),
                ],
            ]);

            foreach (array_merge($balanceRows, $preFinishedBalanceRows) as $row) {
                CourseFinishBalance::query()->create(
                    $this->balances->ledgerRow($report->id, (int) $lockedCourse->id, $row, CourseFinishBalance::LEVEL_COURSE),
                );
                $this->credits->freezeCreditLotExpiry($row['source_snapshot']);
            }

            $lockedCourse->forceFill([
                'status' => CourseStatus::Finished->value,
                'finished_at' => $report->finished_at,
                'finished_by' => $actorId,
                'end_date' => $report->finished_at->toDateString(),
            ])->save();

            OperationLogService::logCreate(
                OperationLog::MODULE_COURSE,
                "课程结课：{$lockedCourse->name}；结算 {$report->settled_students} 人，收款 ¥{$report->collected_amount}，结转 {$report->carried_lessons} 节，作废 {$report->voided_schedules} 节",
                $report,
                ['course_id' => $lockedCourse->id, 'status' => CourseStatus::Finished->value],
            );
            FinancialStatsService::forgetReportCache();

            return $report->fresh(['balances.student', 'balances.courseClass']) ?? $report;
        });
    }

    /**
     * 结课预览（读侧：quoteMonth 纯报价，不写库）。
     *
     * @param  Collection<int, CourseClass>  $classes
     * @param  Collection<int, object>  $enrollments
     * @param  list<array<string, mixed>>  $preFinishedBalanceRows
     * @return array<string, mixed>
     */
    /**
     * @param  Collection<int, CourseClass>  $classes
     * @param  Collection<int, object{course_class_id: int, student_id: int, enrolled_at: string|null}>  $enrollments
     * @param  array<string, mixed>|null  $historicalDebtWarning
     * @param  list<array<string, mixed>>  $preFinishedBalanceRows
     * @return array<string, mixed>
     */
    protected function preview(Course $course, Collection $classes, Collection $enrollments, ?array $historicalDebtWarning, array $preFinishedBalanceRows = []): array
    {
        $debtAmount = 0.0;
        $carriedLessons = 0;
        $cashAmount = 0.0;
        $canceledInstallments = 0;
        $studentRows = [];
        $students = Student::query()
            ->whereIn('id', $enrollments->pluck('student_id'))
            ->get();

        foreach ($enrollments as $enrollment) {
            $class = $classes->firstWhere('id', (int) $enrollment->course_class_id);
            $student = $students->firstWhere('id', (int) $enrollment->student_id)
                ?? Student::query()->findOrFail((int) $enrollment->student_id);
            $balance = $this->credits->balanceFor($student->id, (int) $course->id);
            $monthly = $this->installments->monthlySettlementQuote($student, $class, false, true);
            $isMonthly = $monthly['is_monthly'];
            $collectionAmount = 0.0;
            $additionalLessons = 0;
            $studentCanceledInstallments = count($monthly['cancel_installment_ids']);

            if (! $isMonthly) {
                $quote = $this->quotes->settlementQuote($balance, (float) $course->lesson_price);
                $collectionAmount = Money::round((float) $quote['original_amount']);
                $additionalLessons = $quote['billable_lessons'];
                $debtAmount = Money::add($debtAmount, $collectionAmount);
            }

            $canceledInstallments += $studentCanceledInstallments;
            $projectedBalance = max(0, $balance + $additionalLessons);
            $carriedLessons += $projectedBalance;
            $studentCashAmount = 0.0;

            if ($projectedBalance > 0) {
                $lots = $this->credits->remainingCreditLots($student, (int) $course->id);
                $studentCashAmount = Money::round((float) array_sum(array_column($lots, 'cash_amount')));
                $cashAmount = Money::add($cashAmount, $studentCashAmount);
            }

            $studentRows[] = [
                'student_id' => (int) $student->id,
                'student_name' => $student->name,
                'class_id' => (int) $class->id,
                'class_name' => $class->name,
                'billing_mode' => $isMonthly ? 'monthly' : 'standard',
                'balance_before' => $balance,
                'collection_lessons' => $additionalLessons,
                'collection_amount' => $collectionAmount,
                'balance_after' => $projectedBalance,
                'cash_amount' => $studentCashAmount,
                'canceled_installments' => $studentCanceledInstallments,
            ];
        }

        return [
            'current_month' => now()->format('Y-m'),
            'settled_students' => $enrollments->count(),
            'debt_settlement_amount' => $debtAmount,
            'final_monthly_amount' => 0.0,
            'collected_amount' => $debtAmount,
            'carried_lessons' => $carriedLessons,
            'canceled_installments' => $canceledInstallments,
            'balance_students' => collect($studentRows)->where('balance_after', '>', 0)->count(),
            'balance_cash_amount' => $cashAmount,
            'pre_finished_balance_students' => count($preFinishedBalanceRows),
            'pre_finished_balance_lessons' => array_sum(array_column($preFinishedBalanceRows, 'lessons')),
            'pre_finished_balance_cash_amount' => Money::round((float) array_sum(array_column($preFinishedBalanceRows, 'cash_amount'))),
            'historical_debt_students' => $historicalDebtWarning['count'] ?? 0,
            'historical_debt_amount' => array_sum(array_column($historicalDebtWarning['details'] ?? [], 'amount')),
        ];
    }

    /**
     * 课表截断：保留已点名日期，作废当日未上与未来课表（不缩 end_date）。
     *
     * @param  Collection<int, CourseClass>  $classes
     * @param  list<array{class_id: int, date: string}>  $voidedDetails
     */
    protected function truncateSchedules(Collection $classes, array $voidedDetails): void
    {
        $voidedByClass = collect($voidedDetails)->groupBy('class_id');

        foreach ($classes as $class) {
            $voided = $voidedByClass->get($class->id, collect())
                ->pluck('date')
                ->flip();
            $remainingDates = array_values(array_filter(
                $class->class_dates ?? [],
                fn (string $date): bool => ! $voided->has($date),
            ));
            $class->forceFill([
                'class_dates' => $remainingDates,
                'excluded_dates' => [],
                'status' => ClassStatus::Finished->value,
            ])->save();
        }
    }
}
