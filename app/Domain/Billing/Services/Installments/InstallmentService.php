<?php

namespace App\Domain\Billing\Services\Installments;

use App\Domain\Attendance\Data\AttendanceStatus;
use App\Domain\Attendance\Data\MakeupStatus;
use App\Domain\Attendance\Models\AttendanceRecord;
use App\Domain\Attendance\Models\MakeupClass;
use App\Domain\Billing\Data\BillingMode;
use App\Domain\Billing\Data\InstallmentStatus;
use App\Domain\Billing\Data\LedgerType;
use App\Domain\Billing\Data\PaymentMethod;
use App\Domain\Billing\Data\PaymentStatus;
use App\Domain\Billing\Models\Payment;
use App\Domain\Billing\Models\PaymentInstallment;
use App\Domain\Billing\Services\CreditLedgerService;
use App\Domain\Billing\Services\FinancialStatsService;
use App\Domain\Catalog\Data\CourseStatus;
use App\Domain\Enrollment\Models\Enrollment;
use App\Domain\Enrollment\Query\EnrollmentQuery;
use App\Domain\Scheduling\Models\CourseClass;
use App\Domain\Student\Models\Student;
use App\Models\User;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * 月缴全链路（老仓 PaymentInstallmentService 1070 行移植）。
 *
 * 红线：开通不入账课次（零元壳）；quoteMonth 是唯一月结算法
 * （按到课：present ∪ 已完成补课原班日，请假不计，未点名不计）；
 * 「上一个月、收一个月」——当月未结束不可收（结算末次例外不代收）。
 */
class InstallmentService
{
    public function __construct(
        protected CreditLedgerService $credits,
        protected EnrollmentQuery $enrollments,
    ) {}

    /**
     * 月缴计划起止月：max(开课月, 报名月) → 结课月，夹在 1–12。
     * 新仓班级无 start/end_date 列，起止由 class_dates 首末日推导。
     *
     * @return array{start: CarbonImmutable, end: CarbonImmutable, months: int}
     */
    public function planMonthRange(CourseClass $class, ?CarbonInterface $enrolledAt): array
    {
        $dates = $class->class_dates ?? [];
        $startDate = $dates[0] ?? today()->toDateString();
        $endDate = $dates !== [] ? $dates[array_key_last($dates)] : $startDate;

        $start = CarbonImmutable::parse($startDate)->startOfMonth();
        $end = CarbonImmutable::parse($endDate)->startOfMonth();

        if ($enrolledAt !== null) {
            $enrollMonth = CarbonImmutable::parse($enrolledAt)->startOfMonth();
            if ($enrollMonth->greaterThan($start)) {
                $start = $enrollMonth;
            }
        }

        if ($end->lessThan($start)) {
            $end = $start;
        }

        $months = max(1, min(12, (int) $start->diffInMonths($end) + 1));

        return [
            'start' => $start,
            'end' => $end,
            'months' => $months,
        ];
    }

    /**
     * 开通月缴：自报名月（或开课月，取晚者）建月末应收零元壳，不入账课次。
     *
     * @return Collection<int, PaymentInstallment>
     */
    public function openPlan(
        Student $student,
        CourseClass $class,
        ?float $unitPrice = null,
        ?User $actor = null,
    ): Collection {
        $class->loadMissing('course:id,lesson_price,status');

        if ($class->course->status === CourseStatus::Finished) {
            throw ValidationException::withMessages([
                'course_class_id' => '课程已结课，无法开通月缴。',
            ]);
        }

        $enrollment = Enrollment::query()
            ->where('student_id', $student->id)
            ->where('course_class_id', $class->id)
            ->where('status', 'active')
            ->first();

        if ($enrollment === null) {
            throw ValidationException::withMessages([
                'course_class_id' => '该学员未在本班报名，无法开通月缴。',
            ]);
        }

        if ($this->hasOpenPlan($student->id, $class->id)) {
            throw ValidationException::withMessages([
                'course_class_id' => '该报名已有未结清月缴计划。',
            ]);
        }

        if ($this->hasFullCashPayment($student->id, $class->id)) {
            throw ValidationException::withMessages([
                'course_class_id' => '该报名已有全额缴费，请走一次缴清或退费后再开通月缴。',
            ]);
        }

        $price = $unitPrice !== null
            ? Money::round($unitPrice)
            : Money::round((float) ($class->course->lesson_price ?? 0));

        if ($price < 0) {
            throw ValidationException::withMessages([
                'unit_price' => '单价不能为负。',
            ]);
        }

        $range = $this->planMonthRange($class, $enrollment->enrolled_at);
        $count = $range['months'];
        $anchor = $range['start'];
        $openedAt = now();

        return DB::transaction(function () use ($student, $class, $count, $price, $anchor, $openedAt, $enrollment) {
            // 月缴开通即视为缴费意向成立：报名置 paid（试听顺带确认）
            if ($enrollment->payment_status === \App\Domain\Enrollment\Data\PaymentStatus::Trial) {
                $enrollment->update([
                    'payment_status' => \App\Domain\Enrollment\Data\PaymentStatus::Paid->value,
                    'confirmed_at' => today(),
                    'due_date' => null,
                ]);
            } else {
                $enrollment->update([
                    'payment_status' => \App\Domain\Enrollment\Data\PaymentStatus::Paid->value,
                    'due_date' => null,
                ]);
            }

            $rows = collect();

            for ($i = 1; $i <= $count; $i++) {
                $dueDate = $anchor->addMonths($i - 1)->endOfMonth()->toDateString();

                $rows->push(PaymentInstallment::query()->create([
                    'student_id' => $student->id,
                    'course_class_id' => $class->id,
                    'course_id' => $class->course_id,
                    'package_lessons' => 0,
                    'lessons_credited' => 0,
                    'unit_price' => $price,
                    'total_amount' => 0,
                    'installment_no' => $i,
                    'installment_count' => $count,
                    'amount' => 0,
                    'due_date' => $dueDate,
                    'status' => InstallmentStatus::Pending->value,
                    'plan_opened_at' => $openedAt,
                    'note' => "第 {$i}/{$count} 月月缴",
                ]));
            }

            return $rows;
        });
    }

    /**
     * 开通前预览：计划月数、报名月→上月可收月数（当月未结束不收）、按到课预计收费。
     *
     * @return array{plan_months: int, collectable_months: int, billable_lessons: int, estimated_amount: float, unit_price: float}
     */
    public function previewOpenCollectable(
        Student $student,
        CourseClass $class,
        ?float $unitPrice = null,
    ): array {
        $class->loadMissing('course:id,lesson_price,status');

        $price = $unitPrice !== null
            ? Money::round($unitPrice)
            : Money::round((float) ($class->course->lesson_price ?? 0));

        $enrolledAt = $this->enrollments->enrolledAtFor($class, $student->id);
        $range = $this->planMonthRange($class, $enrolledAt);
        $planMonths = $range['months'];

        $empty = [
            'plan_months' => $planMonths,
            'collectable_months' => 0,
            'billable_lessons' => 0,
            'estimated_amount' => 0.0,
            'unit_price' => $price,
        ];

        // 「上一个月收一个月」：只收到上月（含），当月未结束不可收；起点为报名月。
        $rangeStart = $range['start'];
        $lastClosedMonth = today()->startOfMonth()->subMonth();
        $rangeEnd = $lastClosedMonth->lessThan($range['end'])
            ? $lastClosedMonth
            : $range['end'];

        if ($rangeEnd->lessThan($rangeStart)) {
            return $empty;
        }

        $collectableMonths = min(
            $planMonths,
            max(1, (int) $rangeStart->diffInMonths($rangeEnd) + 1),
        );

        $billable = 0;

        for ($i = 0; $i < $collectableMonths; $i++) {
            $month = $rangeStart->addMonths($i);
            $billable += $this->billableLessonsForMonth($class, $student->id, $month, $enrolledAt);
        }

        return [
            'plan_months' => $planMonths,
            'collectable_months' => $collectableMonths,
            'billable_lessons' => $billable,
            'estimated_amount' => Money::multiply($billable, $price),
            'unit_price' => $price,
        ];
    }

    /**
     * 按到课结算本月应缴（quoteMonth 是唯一月结口径；禁止凭存量 amount=0 跳过）。
     */
    public function settleMonth(PaymentInstallment $installment): PaymentInstallment
    {
        if ($installment->cancelled_at !== null || $installment->status === InstallmentStatus::Cancelled) {
            return $installment;
        }

        if (! in_array($installment->status, [InstallmentStatus::Pending, InstallmentStatus::Overdue], true)) {
            return $installment;
        }

        $class = CourseClass::query()->findOrFail($installment->course_class_id);

        $enrolledAt = $this->enrollments->enrolledAtFor($class, (int) $installment->student_id);

        $quote = $this->quoteMonth(
            $class,
            (int) $installment->student_id,
            $installment->due_date->format('Y-m'),
            $enrolledAt,
            (float) $installment->unit_price,
        );

        $installment->update([
            'lessons_credited' => $quote['lessons'],
            'amount' => $quote['amount'],
        ]);

        return $installment->fresh() ?? $installment;
    }

    /**
     * 某自然月内到课（出勤 ∪ 已完成补课原班日）节数；请假不计、未点名不计。
     */
    protected function billableLessonsForMonth(
        CourseClass $class,
        int $studentId,
        CarbonInterface $month,
        ?CarbonInterface $enrolledAt,
    ): int {
        $monthStart = $month->toDateString();
        $monthEnd = $month->endOfMonth()->toDateString();

        // 报名日之后才计（enrolled_at 为空视为从头在读）
        $classDates = array_values(array_filter(
            $class->class_dates ?? [],
            function (string $date) use ($monthStart, $monthEnd, $enrolledAt): bool {
                if ($date < $monthStart || $date > $monthEnd) {
                    return false;
                }

                return $enrolledAt === null || $date >= $enrolledAt->toDateString();
            },
        ));

        if ($classDates === []) {
            return 0;
        }

        // 先按月宽松取数，再按日期串对齐课表日（date cast 半开区间纪律 #13）
        $classDateSet = array_fill_keys($classDates, true);
        $billableDays = [];
        $graceEnd = CarbonImmutable::parse($monthEnd)
            ->addDays((int) config('edu.installment_month_end_grace_days'))
            ->toDateString();
        $looseStart = CarbonImmutable::parse($monthStart)->subDay()->toDateString();

        $presentRecords = AttendanceRecord::query()
            ->where('student_id', $studentId)
            ->where('course_class_id', $class->id)
            ->where('status', AttendanceStatus::Present->value)
            ->where('class_date', '>=', $looseStart)
            ->where('class_date', '<', $graceEnd)
            ->get();

        foreach ($presentRecords as $record) {
            $day = $record->class_date->toDateString();

            if (isset($classDateSet[$day])) {
                $billableDays[$day] = true;
            }
        }

        $completedMakeups = MakeupClass::query()
            ->where('student_id', $studentId)
            ->where('original_class_id', $class->id)
            ->where('status', MakeupStatus::Completed->value)
            ->where('original_date', '>=', $looseStart)
            ->where('original_date', '<', $graceEnd)
            ->get(['original_date']);

        foreach ($completedMakeups as $makeup) {
            $day = $makeup->original_date->toDateString();

            if (isset($classDateSet[$day])) {
                $billableDays[$day] = true;
            }
        }

        return count($billableDays);
    }

    /**
     * 该期对应自然月是否已过完（上一个月收一个月：当月未结束不可收）。
     */
    public function isMonthClosedForCollect(PaymentInstallment $installment): bool
    {
        return $installment->due_date->startOfMonth()->lt(today()->startOfMonth());
    }

    /**
     * 登记实收：先结算，再按节入账。普通收款仅已过完自然月可收，结算入口可收当月。
     *
     * @param  array{payment_method?: string, payment_date?: string, transaction_no?: string|null, remark?: string|null, amount?: float|int|null, lessons?: int|null}  $paymentMeta
     */
    public function collect(
        PaymentInstallment $installment,
        array $paymentMeta,
        ?User $actor = null,
        bool $allowCurrentMonth = false,
    ): PaymentInstallment {
        if ($installment->cancelled_at !== null || $installment->status === InstallmentStatus::Cancelled) {
            throw ValidationException::withMessages([
                'installment' => '该月缴已取消，无法收款。',
            ]);
        }

        if (! in_array($installment->status, [InstallmentStatus::Pending, InstallmentStatus::Overdue], true)) {
            throw ValidationException::withMessages([
                'installment' => '仅待付或逾期的月缴可登记收款。',
            ]);
        }

        if (! $allowCurrentMonth && ! $this->isMonthClosedForCollect($installment)) {
            throw ValidationException::withMessages([
                'installment' => '该月尚未结束，请等下月再登记收款。',
            ]);
        }

        $method = $paymentMeta['payment_method'] ?? PaymentMethod::Cash->value;

        try {
            PaymentMethod::from($method);
        } catch (\ValueError) {
            throw ValidationException::withMessages([
                'payment_method' => '支付方式无效。',
            ]);
        }

        if (PaymentMethod::from($method) === PaymentMethod::Carry) {
            throw ValidationException::withMessages([
                'payment_method' => '月缴收款不可使用课次结转。',
            ]);
        }

        $collected = DB::transaction(function () use ($installment, $paymentMeta, $method, $actor, $allowCurrentMonth) {
            $locked = PaymentInstallment::query()->whereKey($installment->id)->lockForUpdate()->firstOrFail();
            $courseId = (int) CourseClass::query()->whereKey($locked->course_class_id)->value('course_id');

            if (! in_array($locked->status, [InstallmentStatus::Pending, InstallmentStatus::Overdue], true)) {
                throw ValidationException::withMessages([
                    'installment' => '仅待付或逾期的月缴可登记收款。',
                ]);
            }

            if (! $allowCurrentMonth && ! $this->isMonthClosedForCollect($locked)) {
                throw ValidationException::withMessages([
                    'installment' => '该月尚未结束，请等下月再登记收款。',
                ]);
            }

            $settled = $this->settleMonth($locked);

            $lessons = array_key_exists('lessons', $paymentMeta) && $paymentMeta['lessons'] !== null
                ? max(0, (int) $paymentMeta['lessons'])
                : (int) $settled->lessons_credited;

            $amount = array_key_exists('amount', $paymentMeta) && $paymentMeta['amount'] !== null
                ? Money::round($paymentMeta['amount'])
                : Money::round((float) $settled->amount);

            if ($amount < 0) {
                throw ValidationException::withMessages([
                    'amount' => '收款金额不能为负。',
                ]);
            }

            $settled->update([
                'lessons_credited' => $lessons,
                'amount' => $amount,
            ]);

            $payment = Payment::query()->create([
                'student_id' => $settled->student_id,
                'course_class_id' => $settled->course_class_id,
                'course_id' => $courseId,
                'package_lessons' => $lessons,
                'lessons_purchased' => $lessons,
                'lessons_credited' => 0,
                'unit_price' => $settled->unit_price,
                'original_amount' => $amount,
                'discount_type' => 'none',
                'discount_amount' => 0,
                'final_amount' => $amount,
                'payment_method' => $method,
                'transaction_no' => filled($paymentMeta['transaction_no'] ?? null)
                    ? trim((string) $paymentMeta['transaction_no'])
                    : null,
                'payment_date' => $paymentMeta['payment_date'] ?? today()->toDateString(),
                'status' => PaymentStatus::Paid->value,
                'billing_mode' => BillingMode::Monthly->value,
                'remark' => trim((string) ($paymentMeta['remark'] ?? '')) !== ''
                    ? (string) ($paymentMeta['remark'] ?? '')
                    : "月缴收款：第 {$settled->installment_no}/{$settled->installment_count} 月（到课 {$lessons} 节）",
                'created_by' => $actor?->id,
                'updated_by' => $actor?->id,
            ]);

            if ($lessons > 0) {
                $student = Student::query()->findOrFail($settled->student_id);

                $this->credits->applyDelta($student, LedgerType::Purchase, $lessons, (int) $payment->course_id, [
                    'courseClassId' => $settled->course_class_id,
                    'paymentId' => $payment->id,
                    'remark' => "月缴入账 {$lessons} 课次",
                    'createdBy' => $actor?->id,
                    'expiresAt' => $this->credits->defaultExpiresAt(),
                ]);
            }

            $paidSum = Money::add(
                (float) PaymentInstallment::query()
                    ->where('student_id', $settled->student_id)
                    ->where('course_class_id', $settled->course_class_id)
                    ->where('status', InstallmentStatus::Paid->value)
                    ->whereNull('cancelled_at')
                    ->sum('amount'),
                $amount,
            );

            PaymentInstallment::query()
                ->where('student_id', $settled->student_id)
                ->where('course_class_id', $settled->course_class_id)
                ->whereNull('cancelled_at')
                ->update(['total_amount' => $paidSum]);

            $settled->update([
                'status' => InstallmentStatus::Paid->value,
                'paid_at' => now(),
                'payment_id' => $payment->id,
                'total_amount' => $paidSum,
            ]);

            return $settled->fresh();
        });

        // 资金写操作统一升版财务报表缓存
        FinancialStatsService::forgetReportCache();

        return $collected;
    }

    /**
     * 退费月缴实收单后：冲回该期为待付（切片 5 退费接线时调用）。
     */
    public function reopenAfterRefund(Payment $payment): ?PaymentInstallment
    {
        $row = PaymentInstallment::query()
            ->where('payment_id', $payment->id)
            ->first();

        if ($row === null) {
            return null;
        }

        $row->update([
            'status' => InstallmentStatus::Pending->value,
            'paid_at' => null,
            'payment_id' => null,
        ]);

        $this->refreshPlanTotalAmount((int) $row->student_id, (int) $row->course_class_id);

        return $row->fresh();
    }

    /**
     * 日调度：过期待付期先结算再标逾期。
     */
    public function syncOverdueStatuses(): int
    {
        $candidates = PaymentInstallment::query()
            ->where('status', InstallmentStatus::Pending->value)
            ->whereNull('cancelled_at')
            ->whereDate('due_date', '<', today()->toDateString())
            ->get();

        foreach ($candidates as $row) {
            $this->settleMonth($row);
        }

        return PaymentInstallment::query()
            ->where('status', InstallmentStatus::Pending->value)
            ->whereNull('cancelled_at')
            ->whereDate('due_date', '<', today()->toDateString())
            ->update(['status' => InstallmentStatus::Overdue->value]);
    }

    /**
     * 取消未结清期（退费移班选项，切片 5 接线）。
     */
    public function cancelOpenInstallments(int $studentId, int $courseClassId): int
    {
        return PaymentInstallment::query()
            ->where('student_id', $studentId)
            ->where('course_class_id', $courseClassId)
            ->whereIn('status', [InstallmentStatus::Pending->value, InstallmentStatus::Overdue->value])
            ->whereNull('cancelled_at')
            ->update([
                'status' => InstallmentStatus::Cancelled->value,
                'cancelled_at' => now(),
            ]);
    }

    public function hasOpenPlan(int $studentId, int $courseClassId): bool
    {
        return PaymentInstallment::query()
            ->where('student_id', $studentId)
            ->where('course_class_id', $courseClassId)
            ->whereIn('status', [InstallmentStatus::Pending->value, InstallmentStatus::Overdue->value])
            ->whereNull('cancelled_at')
            ->exists();
    }

    /**
     * @return array{month: string, lessons: int, unit_price: float, amount: float}
     */
    public function quoteMonth(
        CourseClass $class,
        int $studentId,
        string $month,
        ?CarbonInterface $enrolledAt,
        float $unitPrice,
    ): array {
        $monthStart = CarbonImmutable::parse($month.'-01')->startOfMonth();
        $lessons = $this->billableLessonsForMonth($class, $studentId, $monthStart, $enrolledAt);

        return [
            'month' => $monthStart->format('Y-m'),
            'lessons' => $lessons,
            'unit_price' => $unitPrice,
            'amount' => Money::multiply($lessons, $unitPrice),
        ];
    }

    /**
     * 单人结算防线（切片 5 settleAndFinish 接线）：过去月未收即阻断；
     * 当月默认保留不代收（requireCurrentMonthPaid=true 时要求先缴清）。
     *
     * @return array{
     *     is_monthly: bool,
     *     blockers: list<array{type: string, installment_id: int|null, month: string, lessons: int, amount: float}>,
     *     cancel_installment_ids: list<int>,
     *     current_installment: PaymentInstallment|null,
     *     current: array{month: string, lessons: int, unit_price: float, amount: float}|null
     * }
     */
    public function monthlySettlementQuote(
        Student $student,
        CourseClass $courseClass,
        bool $lockForUpdate = false,
        bool $requireCurrentMonthPaid = false,
    ): array {
        $query = PaymentInstallment::query()
            ->where('student_id', $student->id)
            ->where('course_class_id', $courseClass->id)
            ->whereIn('status', [InstallmentStatus::Pending->value, InstallmentStatus::Overdue->value])
            ->whereNull('cancelled_at')
            ->orderBy('due_date')
            ->orderBy('id');

        if ($lockForUpdate) {
            $query->lockForUpdate();
        }

        $installments = $query->get();

        if ($installments->isEmpty()) {
            $hasPlan = PaymentInstallment::query()
                ->where('student_id', $student->id)
                ->where('course_class_id', $courseClass->id)
                ->whereNull('cancelled_at')
                ->exists();

            if (! $hasPlan) {
                return [
                    'is_monthly' => false,
                    'blockers' => [],
                    'cancel_installment_ids' => [],
                    'current_installment' => null,
                    'current' => null,
                ];
            }
        }

        $enrolledAt = $this->enrollments->enrolledAtFor($courseClass, $student->id);
        $currentMonth = today()->format('Y-m');
        $blockers = [];
        $cancelInstallmentIds = [];
        $currentInstallment = null;
        $currentQuote = null;

        foreach ($installments as $installment) {
            $month = $installment->due_date->format('Y-m');

            if ($month < $currentMonth) {
                $quote = $this->quoteMonth(
                    $courseClass,
                    $student->id,
                    $month,
                    $enrolledAt,
                    (float) $installment->unit_price,
                );

                if ($quote['amount'] > 0) {
                    $blockers[] = [
                        'type' => 'monthly_unpaid',
                        'installment_id' => $installment->id,
                        'month' => $month,
                        'lessons' => $quote['lessons'],
                        'amount' => $quote['amount'],
                    ];
                } else {
                    $cancelInstallmentIds[] = $installment->id;
                }

                continue;
            }

            if ($month === $currentMonth) {
                $currentInstallment = $installment;
                $currentQuote = $this->quoteMonth(
                    $courseClass,
                    $student->id,
                    $month,
                    $enrolledAt,
                    (float) $installment->unit_price,
                );

                if ($requireCurrentMonthPaid && $currentQuote['amount'] > 0) {
                    $blockers[] = [
                        'type' => 'monthly_unpaid',
                        'installment_id' => $installment->id,
                        'month' => $month,
                        'lessons' => $currentQuote['lessons'],
                        'amount' => $currentQuote['amount'],
                    ];
                }

                continue;
            }

            $cancelInstallmentIds[] = $installment->id;
        }

        if ($currentInstallment === null && $installments->isNotEmpty()) {
            $paidCurrentInstallment = PaymentInstallment::query()
                ->where('student_id', $student->id)
                ->where('course_class_id', $courseClass->id)
                ->where('status', InstallmentStatus::Paid->value)
                ->whereNull('cancelled_at')
                ->whereDate('due_date', '>=', today()->startOfMonth()->toDateString())
                ->whereDate('due_date', '<=', today()->endOfMonth()->toDateString())
                ->first();
            $currentQuote = $this->quoteMonth(
                $courseClass,
                $student->id,
                $currentMonth,
                $enrolledAt,
                (float) ($paidCurrentInstallment->unit_price ?? $courseClass->course->lesson_price),
            );

            if ($paidCurrentInstallment === null && $currentQuote['lessons'] > 0) {
                $blockers[] = [
                    'type' => 'monthly_current_missing',
                    'installment_id' => null,
                    'month' => $currentMonth,
                    'lessons' => $currentQuote['lessons'],
                    'amount' => $currentQuote['amount'],
                ];
            }
        }

        return [
            'is_monthly' => true,
            'blockers' => $blockers,
            'cancel_installment_ids' => array_values(array_unique($cancelInstallmentIds)),
            'current_installment' => $currentInstallment,
            'current' => $currentQuote,
        ];
    }

    /**
     * 单独学员结算保留当月末次收款；课程结课要求当月先缴清，不在本方法内代收。
     *
     * @return array{is_monthly: bool, payment_id: int|null, collected_lessons: int, collected_amount: float, canceled_installments: int}
     */
    public function finalizeForSettlement(
        Student $student,
        CourseClass $courseClass,
        ?User $actor,
        bool $requireCurrentMonthPaid = false,
    ): array {
        return DB::transaction(function () use ($student, $courseClass, $actor, $requireCurrentMonthPaid): array {
            $quote = $this->monthlySettlementQuote($student, $courseClass, true, $requireCurrentMonthPaid);

            if (! $quote['is_monthly']) {
                return [
                    'is_monthly' => false,
                    'payment_id' => null,
                    'collected_lessons' => 0,
                    'collected_amount' => 0.0,
                    'canceled_installments' => 0,
                ];
            }

            if ($quote['blockers'] !== []) {
                $first = $quote['blockers'][0];
                $message = $first['type'] === 'monthly_current_missing'
                    ? "月缴计划缺少 {$first['month']} 分期，请先检查计划后再结算"
                    : "月缴 {$first['month']} 尚有 {$first['lessons']} 节、¥{$first['amount']} 未收，请先登记月缴收款";

                throw ValidationException::withMessages([
                    'installment' => $message,
                ]);
            }

            $paymentId = null;
            $collectedLessons = 0;
            $collectedAmount = 0.0;
            $currentInstallment = $quote['current_installment'];
            $currentQuote = $quote['current'];

            if (! $requireCurrentMonthPaid && $currentInstallment !== null && $currentQuote !== null && $currentQuote['lessons'] > 0) {
                $payment = Payment::query()->create([
                    'student_id' => $student->id,
                    'course_class_id' => $courseClass->id,
                    'course_id' => $courseClass->course_id,
                    'package_lessons' => $currentQuote['lessons'],
                    'lessons_purchased' => $currentQuote['lessons'],
                    'lessons_credited' => 0,
                    'unit_price' => $currentQuote['unit_price'],
                    'original_amount' => $currentQuote['amount'],
                    'discount_type' => 'none',
                    'discount_amount' => 0,
                    'final_amount' => $currentQuote['amount'],
                    'payment_method' => PaymentMethod::Cash->value,
                    'payment_date' => today()->toDateString(),
                    'status' => PaymentStatus::Paid->value,
                    'billing_mode' => BillingMode::Monthly->value,
                    'remark' => '月缴末次结算（'.$currentQuote['month'].'）',
                    'created_by' => $actor?->id,
                    'updated_by' => $actor?->id,
                ]);

                $this->credits->applyDelta($student, LedgerType::Purchase, $currentQuote['lessons'], (int) $courseClass->course_id, [
                    'courseClassId' => $courseClass->id,
                    'paymentId' => $payment->id,
                    'remark' => "月缴末次结算入账 {$currentQuote['lessons']} 课次",
                    'createdBy' => $actor?->id,
                    'expiresAt' => $this->credits->defaultExpiresAt(),
                ]);

                $currentInstallment->forceFill([
                    'amount' => $currentQuote['amount'],
                    'lessons_credited' => $currentQuote['lessons'],
                    'status' => InstallmentStatus::Paid->value,
                    'payment_id' => $payment->id,
                    'paid_at' => now(),
                ])->save();

                $paymentId = (int) $payment->id;
                $collectedLessons = $currentQuote['lessons'];
                $collectedAmount = $currentQuote['amount'];
            } elseif ($currentInstallment !== null) {
                $quote['cancel_installment_ids'][] = $currentInstallment->id;
            }

            $canceled = 0;

            $cancelIds = array_unique($quote['cancel_installment_ids']);
            $installments = $cancelIds === []
                ? collect()
                : PaymentInstallment::query()->whereKey($cancelIds)->get()->keyBy('id');

            foreach ($cancelIds as $installmentId) {
                $installment = $installments->get((int) $installmentId);

                if ($installment === null || ! $installment->isOpen()) {
                    continue;
                }

                $installment->forceFill([
                    'status' => InstallmentStatus::Cancelled->value,
                    'cancelled_at' => now(),
                    'note' => trim(($installment->note ? $installment->note.'；' : '').'学员结算取消'),
                ])->save();
                $canceled++;
            }

            return [
                'is_monthly' => true,
                'payment_id' => $paymentId,
                'collected_lessons' => $collectedLessons,
                'collected_amount' => $collectedAmount,
                'canceled_installments' => $canceled,
            ];
        });
    }

    /**
     * 一次缴清：有实收金额且入过课次、且不是月缴实收挂靠的缴费单。
     */
    public function hasFullCashPayment(int $studentId, int $courseClassId): bool
    {
        return Payment::query()
            ->where('student_id', $studentId)
            ->where('course_class_id', $courseClassId)
            ->where('status', PaymentStatus::Paid->value)
            ->where('lessons_purchased', '>', 0)
            ->where('final_amount', '>', 0)
            ->whereNotExists(function ($query): void {
                $query->select(\DB::raw(1))
                    ->from('payment_installments')
                    ->whereColumn('payment_installments.payment_id', 'payments.id');
            })
            ->exists();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function forEnrollment(Student $student, CourseClass $class): array
    {
        $rows = PaymentInstallment::query()
            ->where('student_id', $student->id)
            ->where('course_class_id', $class->id)
            ->where('status', '!=', InstallmentStatus::Cancelled->value)
            ->orderBy('installment_no')
            ->get()
            ->map(function (PaymentInstallment $row) {
                if ($row->isOpen()) {
                    $row = $this->settleMonth($row);
                }

                return $this->serialize($row);
            })
            ->all();

        return array_values($rows);
    }

    /**
     * 待付/逾期且自然月已过完的月缴（已 settle），供新建缴费收款。
     * 「上一个月收一个月」：不含当月及未来月。
     *
     * @return list<array<string, mixed>>
     */
    public function openInstallmentsFor(Student $student, CourseClass $class, bool $includeCurrentMonth = false): array
    {
        $currentMonthStart = today()->startOfMonth()->toDateString();

        return array_values(array_filter(
            $this->forEnrollment($student, $class),
            function (array $row) use ($currentMonthStart, $includeCurrentMonth): bool {
                if (! in_array($row['status'], [InstallmentStatus::Pending->value, InstallmentStatus::Overdue->value], true)) {
                    return false;
                }

                $due = $row['due_date'] ?? null;

                if (! is_string($due) || $due === '') {
                    return false;
                }

                $monthStart = CarbonImmutable::parse($due)->startOfMonth()->toDateString();

                return $monthStart < $currentMonthStart
                    || ($includeCurrentMonth && $monthStart === $currentMonthStart);
            },
        ));
    }

    protected function refreshPlanTotalAmount(int $studentId, int $courseClassId): void
    {
        $paidSum = (float) PaymentInstallment::query()
            ->where('student_id', $studentId)
            ->where('course_class_id', $courseClassId)
            ->where('status', InstallmentStatus::Paid->value)
            ->whereNull('cancelled_at')
            ->sum('amount');

        PaymentInstallment::query()
            ->where('student_id', $studentId)
            ->where('course_class_id', $courseClassId)
            ->whereNull('cancelled_at')
            ->update(['total_amount' => Money::round($paidSum)]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function serialize(PaymentInstallment $row): array
    {
        return [
            'id' => $row->id,
            'installment_no' => $row->installment_no,
            'installment_count' => $row->installment_count,
            'amount' => (float) $row->amount,
            'billable_lessons' => (int) $row->lessons_credited,
            'unit_price' => (float) $row->unit_price,
            'due_date' => $row->due_date->toDateString(),
            'status' => $row->status->value,
            'status_label' => $row->status->label(),
            'paid_at' => $row->paid_at !== null ? $row->paid_at->toDateTimeString() : null,
            'payment_id' => $row->payment_id,
            'package_lessons' => $row->package_lessons,
            'total_amount' => (float) $row->total_amount,
            'note' => $row->note,
        ];
    }
}
