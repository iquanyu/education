<?php

namespace App\Domain\Billing\Services;

use App\Domain\Attendance\Data\AttendanceStatus;
use App\Domain\Attendance\Models\AttendanceRecord;
use App\Domain\Billing\Data\LedgerType;
use App\Domain\Billing\Data\PaymentMethod;
use App\Domain\Billing\Data\PaymentStatus;
use App\Domain\Billing\Models\Payment;
use App\Domain\Billing\Models\StudentCourseCredit;
use App\Domain\Billing\Models\StudentCreditLedger;
use App\Domain\Billing\Services\Installments\InstallmentService;
use App\Domain\Catalog\Models\Course;
use App\Domain\Enrollment\Data\EnrollmentStatus;
use App\Domain\Enrollment\Data\PaymentStatus as EnrollmentPaymentStatus;
use App\Domain\Enrollment\Models\Enrollment;
use App\Domain\Scheduling\Models\CourseClass;
use App\Domain\Student\Models\Student;
use App\Models\User;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * 课次账写侧（老仓 StudentCreditService 计费核心移植）。
 *
 * 复式不变量（资金红线）：student_course_credits.lesson_credit ≡
 * sum(student_credit_ledgers.lessons_delta)。一切余额变动必经 applyDelta
 * （唯一写入口；等价锁定实现也必须锁行后同步余额）。
 */
class CreditLedgerService
{
    /**
     * 课次余额变动唯一写入口（事务 + 学员行锁 + 余额行锁 + 流水）。
     *
     * 仅负向且余额穿负且未 allowNegative 时拒绝；正向入账即使仍为负
     * （月缴先上课后缴费）也允许。
     *
     * @param  array{courseClassId?: int|null, paymentId?: int|null, attendanceId?: int|null, remark?: string|null, createdBy?: int|null, allowNegative?: bool, expiresAt?: string|null, sourceLedgerId?: int|null}  $context
     */
    public function applyDelta(
        Student $student,
        LedgerType $type,
        int $lessonsDelta,
        int $courseId,
        array $context = [],
    ): StudentCreditLedger {
        return DB::transaction(function () use ($student, $type, $lessonsDelta, $courseId, $context): StudentCreditLedger {
            Student::query()->lockForUpdate()->findOrFail($student->id);
            $lockedCredit = $this->lockCourseCredit($student->id, $courseId);
            $next = $lockedCredit->lesson_credit + $lessonsDelta;

            $allowNegative = $context['allowNegative'] ?? false;

            if ($lessonsDelta < 0 && $next < 0 && ! $allowNegative) {
                throw new \InvalidArgumentException("学员【{$student->name}】本课课次不足");
            }

            $lockedCredit->update(['lesson_credit' => $next]);

            return StudentCreditLedger::query()->create([
                'student_id' => $student->id,
                'course_id' => $courseId,
                'course_class_id' => $context['courseClassId'] ?? null,
                'payment_id' => $context['paymentId'] ?? null,
                'attendance_id' => $context['attendanceId'] ?? null,
                'type' => $type,
                'lessons_delta' => $lessonsDelta,
                'remark' => $context['remark'] ?? null,
                'expires_at' => $context['expiresAt'] ?? null,
                'source_ledger_id' => $context['sourceLedgerId'] ?? null,
                'created_by' => $context['createdBy'] ?? null,
            ]);
        });
    }

    /**
     * 学员某课程当前余额（负数 = 欠课）。
     */
    public function balanceFor(int $studentId, int $courseId): int
    {
        return (int) (StudentCourseCredit::query()
            ->where('student_id', $studentId)
            ->where('course_id', $courseId)
            ->value('lesson_credit') ?? 0);
    }

    /**
     * 锁定余额行（不存在则插 0 值行再锁——保证后续 update 不空转）。
     */
    protected function lockCourseCredit(int $studentId, int $courseId): StudentCourseCredit
    {
        $credit = StudentCourseCredit::query()
            ->where('student_id', $studentId)
            ->where('course_id', $courseId)
            ->lockForUpdate()
            ->first();

        if ($credit !== null) {
            return $credit;
        }

        StudentCourseCredit::query()->create([
            'student_id' => $studentId,
            'course_id' => $courseId,
            'lesson_credit' => 0,
        ]);

        return StudentCourseCredit::query()
            ->where('student_id', $studentId)
            ->where('course_id', $courseId)
            ->lockForUpdate()
            ->firstOrFail();
    }

    /**
     * 学员全部课程余额合计（健康度/展示用）。
     */
    public function totalBalanceFor(int $studentId): int
    {
        return (int) StudentCourseCredit::query()
            ->where('student_id', $studentId)
            ->sum('lesson_credit');
    }

    /**
     * 同学员同班已 paid 且未退净覆盖的课次合计（二次加收红线：
     * 不允许把整段课表重算成再收一整个包）。
     */
    public function alreadyCoveredLessons(int $studentId, int $courseClassId): int
    {
        return (int) Payment::query()
            ->where('student_id', $studentId)
            ->where('course_class_id', $courseClassId)
            ->where('status', PaymentStatus::Paid)
            ->sum('lessons_purchased');
    }

    /**
     * 报名视角的课时范围（老仓 packageLessonsForEnrollment）：
     * package_lessons = min(课程固定包 − 报名日前节数, 报名日后剩余课表)；
     * 固定包 ≤ 0 时退化为整个课表长度；多排超出固定包的课不收费。
     *
     * @return array{package_lessons: int, package_cap: int, skipped_before_enroll: int, remaining_from_enroll: int}
     */
    public function packageLessonsForEnrollment(CourseClass $courseClass, ?CarbonInterface $enrolledAt = null): array
    {
        $courseClass->loadMissing('course:id,total_lessons');
        $classDates = $courseClass->class_dates ?? [];
        $packageCap = (int) ($courseClass->course->total_lessons ?? 0);

        if ($packageCap <= 0) {
            $packageCap = count($classDates);
        }

        if ($classDates === []) {
            return [
                'package_lessons' => max(0, $packageCap),
                'package_cap' => max(0, $packageCap),
                'skipped_before_enroll' => 0,
                'remaining_from_enroll' => 0,
            ];
        }

        $enrolledDate = $enrolledAt?->format('Y-m-d');

        if ($enrolledDate === null) {
            $skipped = 0;
            $remaining = count($classDates);
        } else {
            $skipped = count(array_filter($classDates, fn (string $date) => $date < $enrolledDate));
            $remaining = count(array_filter($classDates, fn (string $date) => $date >= $enrolledDate));
        }

        $afterSkip = max(0, $packageCap - $skipped);

        return [
            'package_lessons' => min($afterSkip, $remaining),
            'package_cap' => $packageCap,
            'skipped_before_enroll' => $skipped,
            'remaining_from_enroll' => $remaining,
        ];
    }

    /**
     * 剩余课次批次（FIFO 消耗后）：现金可退性只来自 lot——
     * purchase/opening/carry 且关联已实收（Paid、final>0、非 carry 方式）。
     * 负流水按 FIFO 从既有 lot 扣减，扣不动的欠债向后摊（unallocatedDebt）。
     *
     * @return list<array{ledger_id: int, type: string, course_class_id: int|null, payment_id: int|null, remaining: int, expires_at: string|null, source_kind: string, cash_amount: float}>
     */
    public function remainingCreditLots(Student $student, int $courseId, bool $lockForUpdate = false): array
    {
        $query = StudentCreditLedger::query()
            ->with('payment')
            ->where('student_id', $student->id)
            ->where('course_id', $courseId)
            ->orderBy('id');

        if ($lockForUpdate) {
            $query->lockForUpdate();
        }

        $lots = [];
        $unallocatedDebt = 0;

        foreach ($query->get() as $ledger) {
            $delta = (int) $ledger->lessons_delta;

            if ($delta > 0) {
                if (! in_array($ledger->type, [
                    LedgerType::Purchase,
                    LedgerType::Opening,
                    LedgerType::Carry,
                    LedgerType::Adjust,
                ], true)) {
                    continue;
                }

                $remaining = $delta;
                $allocatedDebt = min($remaining, $unallocatedDebt);
                $remaining -= $allocatedDebt;
                $unallocatedDebt -= $allocatedDebt;

                if ($remaining <= 0) {
                    continue;
                }

                $payment = $ledger->payment;
                // 现金来源以「关联已实收缴费单」为准：purchase/carry 正常带 payment_id；
                // 历史回算 opening 也可能带；普通补录无 payment_id 仍为非现金
                $isCash = in_array($ledger->type, [
                    LedgerType::Purchase,
                    LedgerType::Opening,
                    LedgerType::Carry,
                ], true)
                    && $payment !== null
                    && $payment->status === PaymentStatus::Paid
                    && (float) $payment->final_amount > 0
                    && $payment->payment_method !== PaymentMethod::Carry;
                $cashLessons = 0;
                $cashAmount = 0.0;
                $paidTotal = 0;
                $unitPrice = 0.0;

                if ($isCash) {
                    // 现金口径（2027-01-01 拍板）：实付 ÷ 原单价 = 实购课次，
                    // 超出部分视为优惠赠送——消耗顺序先实购后赠送，赠送不退现金，
                    // 现金金额 = 剩余课次中实购部分 × 原单价（单价固定不出小数）
                    $unitPrice = (float) ($payment->unit_price > 0
                        ? $payment->unit_price
                        : Money::divide((float) $payment->final_amount, max(1, (int) $payment->lessons_purchased)));
                    $purchased = max(0, (int) $payment->lessons_purchased);
                    $paidTotal = $unitPrice > 0
                        ? min($purchased, (int) floor(Money::divide((float) $payment->final_amount, $unitPrice)))
                        : 0;
                    $consumedFromLot = $delta - $remaining;
                    $cashLessons = max(0, min($remaining, $paidTotal - min($paidTotal, $consumedFromLot)));
                    $cashAmount = Money::multiply($cashLessons, $unitPrice);
                }

                $lots[] = [
                    'ledger_id' => (int) $ledger->id,
                    'type' => $ledger->type->value,
                    'course_class_id' => $ledger->course_class_id !== null ? (int) $ledger->course_class_id : null,
                    'payment_id' => $payment !== null ? (int) $payment->id : null,
                    'remaining' => $remaining,
                    'expires_at' => $ledger->expires_at?->toDateString(),
                    'source_kind' => $isCash && $cashLessons > 0 ? 'cash' : 'noncash',
                    'cash_lessons' => $cashLessons,
                    'cash_amount' => $cashAmount,
                    'lot_lessons' => $delta,
                    'paid_lessons' => $paidTotal,
                    'unit_price' => $unitPrice,
                ];

                continue;
            }

            if ($delta >= 0) {
                continue;
            }

            $need = abs($delta);

            foreach ($lots as $index => $lot) {
                if ($need <= 0) {
                    break;
                }

                $remainingBefore = $lot['remaining'];
                $take = min($remainingBefore, $need);
                $keptLessons = $remainingBefore - $take;
                $lots[$index]['remaining'] = $keptLessons;

                // 消耗后按「先实购后赠送」重算本 lot 现金：已消耗 = lot 总量 − 剩余，
                // 实购被优先消耗，剩余中实购部分 = max(0, paid_total − 已消耗)
                if ($keptLessons > 0 && $lot['paid_lessons'] > 0) {
                    $consumedFromLot = $lot['lot_lessons'] - $keptLessons;
                    $keptPaid = max(0, min($keptLessons, $lot['paid_lessons'] - min($lot['paid_lessons'], $consumedFromLot)));
                    $lots[$index]['cash_lessons'] = $keptPaid;
                    $lots[$index]['cash_amount'] = Money::multiply($keptPaid, $lot['unit_price']);
                    $lots[$index]['source_kind'] = $keptPaid > 0 ? 'cash' : 'noncash';
                } else {
                    $lots[$index]['cash_lessons'] = 0;
                    $lots[$index]['cash_amount'] = 0.0;
                    $lots[$index]['source_kind'] = 'noncash';
                }

                $need -= $take;
            }

            $unallocatedDebt += $need;
            $lots = array_values(array_filter($lots, fn (array $lot): bool => $lot['remaining'] > 0));
        }

        return $lots;
    }

    /**
     * 跨课程转班：将源课程余额整体结转到目标课程（可为负，老仓 §同口径移植）。
     *
     * 正余额按来源 lot 逐笔结转，保留原缴费单与现金口径，
     * 使目标课程再次结课时仍能按现金来源退费；
     * 负余额（欠课）无现金来源，按整体结转；
     * 无流水来源的余额（历史数据）按非现金整体结转，不凭空产生现金口径。
     *
     * @return int 实际结转课次（负余额时为负数）
     */
    public function transferCourseBalance(
        Student $student,
        int $fromCourseId,
        int $toCourseId,
        ?int $fromClassId = null,
        ?int $toClassId = null,
        ?int $createdBy = null,
        ?string $remark = null,
    ): int {
        if ($fromCourseId === $toCourseId) {
            throw new \InvalidArgumentException('转出课程与转入课程相同，无需结转课次余额');
        }

        $label = $remark ?: '转班结转';

        $balance = $this->balanceFor($student->id, $fromCourseId);

        if ($balance === 0) {
            return 0;
        }

        if ($balance < 0) {
            $this->applyDelta($student, LedgerType::Adjust, -$balance, $fromCourseId, [
                'courseClassId' => $fromClassId,
                'remark' => "{$label}（转出）",
                'createdBy' => $createdBy,
                'allowNegative' => true,
            ]);

            $this->applyDelta($student, LedgerType::Adjust, $balance, $toCourseId, [
                'courseClassId' => $toClassId,
                'remark' => "{$label}（转入）",
                'createdBy' => $createdBy,
                'allowNegative' => true,
            ]);

            return $balance;
        }

        $lots = $this->remainingCreditLots($student, $fromCourseId, true);
        $lotTotal = array_sum(array_map(fn (array $lot): int => (int) $lot['remaining'], $lots));

        if ($lotTotal > $balance) {
            throw new \InvalidArgumentException("课次明细（{$lotTotal} 节）多于课程余额（{$balance} 节），本次结转已取消");
        }

        $moved = 0;

        foreach ($lots as $lot) {
            $remaining = (int) $lot['remaining'];

            if ($remaining <= 0) {
                continue;
            }

            $isCash = $lot['source_kind'] === 'cash' && (float) $lot['cash_amount'] > 0;
            $paymentId = $isCash ? ($lot['payment_id'] ?? null) : null;

            // 转出流水不写 source_ledger_id：adjust + 负向 + source_ledger_id 会被识别为「补录冲正」
            $out = $this->applyDelta($student, LedgerType::Adjust, -$remaining, $fromCourseId, [
                'courseClassId' => $fromClassId,
                'paymentId' => $paymentId,
                'remark' => "{$label}（转出，来源流水 #{$lot['ledger_id']}）",
                'createdBy' => $createdBy,
                'allowNegative' => true,
            ]);

            $this->applyDelta($student, $isCash ? LedgerType::Carry : LedgerType::Adjust, $remaining, $toCourseId, [
                'courseClassId' => $toClassId,
                'paymentId' => $paymentId,
                'remark' => "{$label}（转入，来源流水 #{$lot['ledger_id']}）",
                'createdBy' => $createdBy,
                'allowNegative' => true,
                'expiresAt' => $lot['expires_at'] ?? null,
                'sourceLedgerId' => (int) $out->id,
            ]);

            $moved += $remaining;
        }

        // 无流水来源的余额（历史数据或直接写入余额）：按非现金整体结转，不凭空产生现金口径
        $remainder = $balance - $moved;

        if ($remainder > 0) {
            $this->applyDelta($student, LedgerType::Adjust, -$remainder, $fromCourseId, [
                'courseClassId' => $fromClassId,
                'remark' => "{$label}（转出）",
                'createdBy' => $createdBy,
                'allowNegative' => true,
            ]);

            $this->applyDelta($student, LedgerType::Adjust, $remainder, $toCourseId, [
                'courseClassId' => $toClassId,
                'remark' => "{$label}（转入）",
                'createdBy' => $createdBy,
                'allowNegative' => true,
            ]);

            $moved += $remainder;
        }

        return $moved;
    }

    /**
     * 计算本笔缴费的可退课次与金额（三层封顶：lot 剩余 × 实际入账 × 当前正余额）。
     *
     * @param  int|null  $availableBalance  逐笔退费时传入剩余可用余额，避免多笔合计超出余额
     * @return array{purchased: int, credited: int, consumed: int, refundable_lessons: int, unit_price: float, effective_unit_price: float, refund_amount: float, final_amount: float}
     */
    public function refundQuote(Payment $payment, ?int $availableBalance = null): array
    {
        $purchased = max(0, (int) $payment->lessons_purchased);
        $unitPrice = Money::round((float) $payment->unit_price);
        $finalAmount = Money::round((float) $payment->final_amount);
        $effectiveUnitPrice = $purchased > 0
            ? Money::divide($finalAmount, $purchased)
            : 0.0;

        $student = Student::query()->findOrFail((int) $payment->student_id);

        // 实际入账课次以流水为准：历史回算（opening）可能少于缴费单登记数，
        // 只按登记数算会把未入账的课次也退成现金。
        $credited = (int) StudentCreditLedger::query()
            ->where('student_id', $payment->student_id)
            ->where('course_id', $payment->course_id)
            ->whereIn('type', [LedgerType::Purchase, LedgerType::Opening, LedgerType::Carry])
            ->where('payment_id', $payment->id)
            ->sum('lessons_delta');

        $capacity = $credited > 0 ? min($credited, $purchased) : $purchased;

        // 可退课次直接取该缴费单在本课程剩余的 lot：消耗、转出、冲正、过期都已扣除
        $remainingLots = 0;

        foreach ($this->remainingCreditLots($student, (int) $payment->course_id) as $lot) {
            if ($lot['payment_id'] === (int) $payment->id) {
                $remainingLots += (int) $lot['remaining'];
            }
        }

        $refundableLessons = min($remainingLots, $capacity);

        // 兜底：可退课次不应超过该学员在本课程当前实际剩余的正余额
        $balanceCap = max(0, $this->balanceFor((int) $payment->student_id, (int) $payment->course_id));

        if ($availableBalance !== null) {
            $balanceCap = min($balanceCap, max(0, $availableBalance));
        }

        $refundableLessons = min($refundableLessons, $balanceCap);
        $consumedForPayment = max(0, $capacity - $refundableLessons);

        $refundAmount = Money::min(
            Money::multiply($refundableLessons, $effectiveUnitPrice),
            $finalAmount,
        );

        return [
            'purchased' => $purchased,
            'credited' => $capacity,
            'consumed' => $consumedForPayment,
            'refundable_lessons' => $refundableLessons,
            'unit_price' => $unitPrice,
            'effective_unit_price' => $effectiveUnitPrice,
            'refund_amount' => $refundAmount,
            'final_amount' => $finalAmount,
        ];
    }

    /**
     * 退费扣回课次（refund 负向流水；只扣回可退课次与当前正余额的较小值）。
     */
    public function reversePurchase(Student $student, Payment $payment, ?int $createdBy = null, ?int $refundableLessons = null): void
    {
        $purchased = (int) $payment->lessons_purchased;

        if ($purchased <= 0) {
            return;
        }

        $targetReverse = $refundableLessons ?? $purchased;

        DB::transaction(function () use ($student, $payment, $purchased, $createdBy, $targetReverse): void {
            $lockedCredit = $this->lockCourseCredit($student->id, (int) $payment->course_id);
            $toReverse = min($targetReverse, max(0, (int) $lockedCredit->lesson_credit));

            if ($toReverse <= 0) {
                return;
            }

            // 备注按实际入账课次描述，避免历史回算数据下「已消耗」被高估
            $credited = (int) StudentCreditLedger::query()
                ->where('payment_id', $payment->id)
                ->where('course_id', $payment->course_id)
                ->whereIn('type', [LedgerType::Purchase, LedgerType::Opening, LedgerType::Carry])
                ->sum('lessons_delta');
            $base = $credited > 0 ? min($credited, $purchased) : $purchased;

            $remark = "退费扣回 {$toReverse} 课次";

            if ($toReverse < $base) {
                $consumed = $base - $toReverse;
                $remark .= "（本笔入账 {$base}，已消耗约 {$consumed}）";
            }

            $lockedCredit->update([
                'lesson_credit' => $lockedCredit->lesson_credit - $toReverse,
            ]);

            StudentCreditLedger::query()->create([
                'student_id' => $student->id,
                'type' => LedgerType::Refund,
                'lessons_delta' => -$toReverse,
                'course_class_id' => $payment->course_class_id,
                'course_id' => $payment->course_id,
                'payment_id' => $payment->id,
                'attendance_id' => null,
                'remark' => $remark,
                'created_by' => $createdBy,
            ]);
        });
    }

    /**
     * 结课退费计划：按缴费先后逐笔算出可退现金课次与金额（余额逐笔递减），
     * 非现金余额单列——它没有对应实收，只能冲正或结转，不能退现金。
     *
     * @return array{total_lessons: int, cash_lessons: int, noncash_lessons: int, refund_amount: float, refunds: list<array{payment_id: int, lessons: int, amount: float}>}
     */
    public function refundPlan(Student|int $student, int $courseId, ?int $knownBalance = null): array
    {
        $studentId = $student instanceof Student ? (int) $student->id : (int) $student;
        $balance = max(0, $knownBalance ?? $this->balanceFor($studentId, $courseId));

        if ($balance === 0) {
            return [
                'total_lessons' => 0,
                'cash_lessons' => 0,
                'noncash_lessons' => 0,
                'refund_amount' => 0.0,
                'refunds' => [],
            ];
        }

        $lots = $this->remainingCreditLots(Student::query()->findOrFail($studentId), $courseId);

        $cashLessons = 0;
        $noncashLessons = 0;
        $cashByPayment = [];

        foreach ($lots as $lot) {
            $remaining = (int) $lot['remaining'];

            if ($remaining <= 0) {
                continue;
            }

            if ($lot['source_kind'] === 'cash' && $lot['payment_id'] !== null) {
                $paymentId = (int) $lot['payment_id'];
                $cashLessons += $remaining;
                $cashByPayment[$paymentId] = ($cashByPayment[$paymentId] ?? 0) + $remaining;

                continue;
            }

            $noncashLessons += $remaining;
        }

        $refunds = [];
        $refundAmount = 0.0;
        $running = $balance;

        if ($cashByPayment !== []) {
            $payments = Payment::query()
                ->whereIn('id', array_keys($cashByPayment))
                ->where('status', PaymentStatus::Paid)
                ->orderBy('payment_date')
                ->orderBy('id')
                ->get();

            foreach ($payments as $paid) {
                if ($running <= 0) {
                    break;
                }

                $lessons = min($cashByPayment[(int) $paid->id], $running);

                $finalAmount = Money::round((float) $paid->final_amount);
                $unitPrice = (int) $paid->lessons_purchased > 0
                    ? Money::divide($finalAmount, (int) $paid->lessons_purchased)
                    : 0.0;
                $amount = Money::min(Money::multiply($lessons, $unitPrice), $finalAmount);

                $refunds[] = [
                    'payment_id' => (int) $paid->id,
                    'lessons' => $lessons,
                    'amount' => $amount,
                ];
                $refundAmount = Money::round($refundAmount + $amount);
                $running -= $lessons;
            }
        }

        return [
            'total_lessons' => $cashLessons + $noncashLessons,
            'cash_lessons' => $cashLessons,
            'noncash_lessons' => $noncashLessons,
            'refund_amount' => $refundAmount,
            'refunds' => $refunds,
        ];
    }

    /**
     * 一次缴清/买节预收后请假：结课时可结转余额或退未上课次（§2.7）。
     *
     * @return array{leave_after_payment: int, positive_balance: int, carry_lessons: int, cash_lessons: int, noncash_lessons: int, refundable_lessons: int, refund_amount: float, effective_unit_price: float, payment_id: int|null, refunds: list<array{payment_id: int, lessons: int, amount: float}>}
     */
    public function prepaidLeaveSettlement(Student $student, CourseClass $courseClass, ?int $knownBalance = null): array
    {
        $courseId = (int) $courseClass->course_id;
        $positiveBalance = max(0, $knownBalance ?? $this->balanceFor($student->id, $courseId));

        $paidPayments = Payment::query()
            ->where('student_id', $student->id)
            ->where('course_class_id', $courseClass->id)
            ->where('status', PaymentStatus::Paid)
            ->whereIn('billing_mode', ['full', 'lessons'])
            ->orderBy('payment_date')
            ->orderBy('id')
            ->get();

        $leaveAfterPayment = 0;

        if ($paidPayments->isNotEmpty()) {
            $earliestPaidOn = $paidPayments
                ->map(fn (Payment $p) => $p->payment_date->toDateString())
                ->filter()
                ->min();

            if ($earliestPaidOn !== null) {
                $looseStart = CarbonImmutable::parse($earliestPaidOn)->subDay();
                $leaveAfterPayment = (int) AttendanceRecord::query()
                    ->where('student_id', $student->id)
                    ->where('course_class_id', $courseClass->id)
                    ->where('status', AttendanceStatus::Leave->value)
                    ->where('class_date', '>', $looseStart)
                    ->count();
            }
        }

        $latestPaid = $paidPayments->last();
        $effectiveUnitPrice = $latestPaid !== null && (int) $latestPaid->lessons_purchased > 0
            ? Money::divide(Money::round((float) $latestPaid->final_amount), (int) $latestPaid->lessons_purchased)
            : 0.0;

        $plan = $this->refundPlan($student, $courseId, $positiveBalance);

        return [
            'leave_after_payment' => $leaveAfterPayment,
            'positive_balance' => $positiveBalance,
            'carry_lessons' => $positiveBalance,
            'cash_lessons' => $plan['cash_lessons'],
            'noncash_lessons' => $plan['noncash_lessons'],
            'refundable_lessons' => $plan['cash_lessons'],
            'refund_amount' => $plan['refund_amount'],
            'effective_unit_price' => $effectiveUnitPrice,
            'payment_id' => $plan['refunds'][0]['payment_id'] ?? null,
            'refunds' => $plan['refunds'],
        ];
    }

    /**
     * 结课选「结转」：余额不动，记一笔零值结转流水便于对账（§2.7；不破坏 sum(delta)=余额）。
     */
    public function recordPrepaidLeaveCarry(Student $student, CourseClass $courseClass, int $carryLessons, ?int $createdBy = null): ?StudentCreditLedger
    {
        if ($carryLessons <= 0) {
            return null;
        }

        return $this->applyDelta($student, LedgerType::Carry, 0, (int) $courseClass->course_id, [
            'courseClassId' => (int) $courseClass->id,
            'remark' => "预收请假结转，保留余额 {$carryLessons} 节至下期",
            'createdBy' => $createdBy,
            'allowNegative' => true,
        ]);
    }

    /**
     * 结课余额冻结有效期：剩余 lot 的 expires_at 置空
     * （结课剩余权益不过期；老仓 freezeCreditLotExpiry 移植）。
     *
     * @param  list<array<string, mixed>>  $lots
     */
    public function freezeCreditLotExpiry(array $lots): void
    {
        $ledgerIds = collect($lots)
            ->filter(fn (array $lot): bool => (int) ($lot['remaining'] ?? 0) > 0 && ($lot['expires_at'] ?? null) !== null)
            ->pluck('ledger_id')
            ->all();

        if ($ledgerIds === []) {
            return;
        }

        StudentCreditLedger::query()->whereIn('id', $ledgerIds)->update(['expires_at' => null]);
    }

    /**
     * 结课余额冲正作废（refund/adjust 负向；非现金余额不出凭证只能冲正）。
     */
    public function recordFinishReduction(
        Student $student,
        CourseClass $courseClass,
        int $lessons,
        LedgerType $type,
        ?int $paymentId,
        ?int $sourceLedgerId,
        ?int $actorId,
        string $remark,
    ): StudentCreditLedger {
        if ($lessons <= 0 || ! in_array($type, [LedgerType::Refund, LedgerType::Adjust], true)) {
            throw new \InvalidArgumentException('结课余额冲正参数无效');
        }

        return $this->applyDelta($student, $type, -$lessons, (int) $courseClass->course_id, [
            'courseClassId' => (int) $courseClass->id,
            'paymentId' => $paymentId,
            'remark' => $remark,
            'createdBy' => $actorId,
            'sourceLedgerId' => $sourceLedgerId,
        ]);
    }

    /**
     * 余额变化后同步本班报名缴费状态（负→欠费；非负且曾欠费/待缴→按余额）。
     * 月缴生先上课后结算：负余额不把报名改成 overdue，逾期看月缴行。
     */
    public function syncEnrollmentPaymentStatusAfterBalanceChange(
        Student $student,
        int $courseClassId,
        int $courseId,
        ?InstallmentService $installments = null,
    ): void {
        if ($installments !== null && $installments->hasOpenPlan((int) $student->id, $courseClassId)) {
            return;
        }

        $credit = $this->balanceFor($student->id, $courseId);

        if ($credit < 0) {
            Enrollment::query()
                ->where('student_id', $student->id)
                ->where('course_class_id', $courseClassId)
                ->where('status', EnrollmentStatus::Active)
                ->whereIn('payment_status', ['trial', 'pending_payment', 'paid', 'overdue'])
                ->update([
                    'payment_status' => EnrollmentPaymentStatus::Overdue->value,
                    'due_date' => null,
                ]);

            return;
        }

        Enrollment::query()
            ->where('student_id', $student->id)
            ->where('course_class_id', $courseClassId)
            ->where('status', EnrollmentStatus::Active)
            ->where('payment_status', 'overdue')
            ->update([
                'payment_status' => $credit === 0
                    ? EnrollmentPaymentStatus::PendingPayment->value
                    : EnrollmentPaymentStatus::Paid->value,
                'due_date' => null,
            ]);

        if ($credit === 0) {
            Enrollment::query()
                ->where('student_id', $student->id)
                ->where('course_class_id', $courseClassId)
                ->where('status', EnrollmentStatus::Active)
                ->where('payment_status', 'paid')
                ->update([
                    'payment_status' => EnrollmentPaymentStatus::PendingPayment->value,
                    'due_date' => null,
                ]);
        }
    }

    /**
     * 删除一行流水并同步余额（applyDelta 的逆操作，供「冲正行删除恢复」用）。
     * 资金红线唯一豁口：老仓 syncAttendanceConsumption 删 adjust 行的同款实现——
     * 余额与流水同步回退，sum(delta) ≡ balance 不变量保持。
     */
    public function removeLedgerWithBalance(Student $student, int $courseId, StudentCreditLedger $ledger): void
    {
        DB::transaction(function () use ($student, $courseId, $ledger): void {
            $locked = StudentCreditLedger::query()->whereKey($ledger->id)->lockForUpdate()->firstOrFail();
            $lockedCredit = $this->lockCourseCredit($student->id, $courseId);

            $lockedCredit->update([
                'lesson_credit' => $lockedCredit->lesson_credit - (int) $locked->lessons_delta,
            ]);

            $locked->delete();
        });
    }

    /**
     * 冲正一笔补录（老仓 reverseOpeningCredit）：写 adjust 负向流水
     * （source_ledger_id 指向原 opening），并同步本课报名缴费状态。
     */
    public function reverseOpening(StudentCreditLedger $opening, ?User $actor = null, ?string $remark = null): StudentCreditLedger
    {
        if ($opening->type !== LedgerType::Opening) {
            throw new \InvalidArgumentException('仅可冲正补录（opening）流水');
        }

        $lessons = (int) $opening->lessons_delta;

        if ($lessons <= 0) {
            throw new \InvalidArgumentException("补录流水 #{$opening->id} 节数非正，不可冲正");
        }

        $courseId = (int) $opening->course_id;

        if ($this->openingHasBeenReversed($opening)) {
            throw new \InvalidArgumentException("补录流水 #{$opening->id} 已冲正，勿重复操作");
        }

        $student = Student::query()->findOrFail((int) $opening->student_id);

        return DB::transaction(function () use ($opening, $lessons, $courseId, $student, $actor, $remark): StudentCreditLedger {
            $this->applyDelta($student, LedgerType::Adjust, -$lessons, $courseId, [
                'courseClassId' => $opening->course_class_id !== null ? (int) $opening->course_class_id : null,
                'remark' => $remark ?? "冲正补录 #{$opening->id}（{$lessons} 节）".($opening->remark !== null && $opening->remark !== '' ? "：{$opening->remark}" : ''),
                'createdBy' => $actor?->id,
                'sourceLedgerId' => (int) $opening->id,
                'allowNegative' => true,
            ]);

            if ($opening->course_class_id !== null) {
                $this->syncEnrollmentPaymentStatusAfterBalanceChange(
                    $student,
                    (int) $opening->course_class_id,
                    $courseId,
                );
            }

            return StudentCreditLedger::query()
                ->where('source_ledger_id', $opening->id)
                ->where('lessons_delta', '<', 0)
                ->latest('id')
                ->firstOrFail();
        });
    }

    /**
     * 该补录流水是否已被冲正（存在指向它的负向流水）。
     */
    public function openingHasBeenReversed(StudentCreditLedger $opening): bool
    {
        return StudentCreditLedger::query()
            ->where('source_ledger_id', $opening->id)
            ->where('lessons_delta', '<', 0)
            ->exists();
    }

    /**
     * 过期核销：对已过有效期且仍有剩余的购买/补录/结转 lot 记 expire 负向流水
     * （只核销当前正余额内的部分；结课课程跳过——Phase 7 结课台账接管）。
     *
     * @return array{expired_lots: int, expired_lessons: int}
     */
    public function expireDueCredits(?CarbonInterface $asOf = null): array
    {
        $asOfDate = ($asOf ?? today())->toDateString();
        $expiredLots = 0;
        $expiredLessons = 0;

        $pairs = StudentCreditLedger::query()
            ->whereIn('type', [LedgerType::Purchase, LedgerType::Opening, LedgerType::Carry])
            ->whereNotNull('expires_at')
            ->whereDate('expires_at', '<', $asOfDate)
            ->select('student_id', 'course_id')
            ->distinct()
            ->get();

        foreach ($pairs as $pair) {
            $result = $this->expireDueCreditsForCourse((int) $pair->student_id, (int) $pair->course_id, $asOfDate);
            $expiredLots += $result['expired_lots'];
            $expiredLessons += $result['expired_lessons'];
        }

        return [
            'expired_lots' => $expiredLots,
            'expired_lessons' => $expiredLessons,
        ];
    }

    /**
     * @return array{expired_lots: int, expired_lessons: int}
     */
    public function expireDueCreditsForCourse(int $studentId, int $courseId, ?string $asOfDate = null): array
    {
        if (Course::query()->whereKey($courseId)->where('status', 'finished')->exists()) {
            return ['expired_lots' => 0, 'expired_lessons' => 0];
        }

        $asOfDate ??= today()->toDateString();
        $student = Student::query()->findOrFail($studentId);

        return DB::transaction(function () use ($student, $courseId, $asOfDate) {
            $ledgers = StudentCreditLedger::query()
                ->where('student_id', $student->id)
                ->where('course_id', $courseId)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            /** @var list<array{id: int, expires_at: string|null, remaining: int}> $lots */
            $lots = [];

            foreach ($ledgers as $ledger) {
                if (in_array($ledger->type, [LedgerType::Purchase, LedgerType::Opening, LedgerType::Carry], true)
                    && (int) $ledger->lessons_delta > 0) {
                    $lots[] = [
                        'id' => (int) $ledger->id,
                        'expires_at' => $ledger->expires_at?->format('Y-m-d'),
                        'remaining' => (int) $ledger->lessons_delta,
                    ];

                    continue;
                }

                if ((int) $ledger->lessons_delta >= 0) {
                    continue;
                }

                $need = abs((int) $ledger->lessons_delta);
                foreach ($lots as $index => $lot) {
                    if ($need <= 0) {
                        break;
                    }
                    $take = min($lot['remaining'], $need);
                    $lots[$index]['remaining'] -= $take;
                    $need -= $take;
                }
            }

            $balance = $this->balanceFor($student->id, $courseId);
            $expiredLots = 0;
            $expiredLessons = 0;

            foreach ($lots as $lot) {
                if ($lot['remaining'] <= 0) {
                    continue;
                }

                if ($lot['expires_at'] === null || $lot['expires_at'] >= $asOfDate) {
                    continue;
                }

                $toExpire = min($lot['remaining'], max(0, $balance));

                if ($toExpire <= 0) {
                    continue;
                }

                $this->applyDelta($student, LedgerType::Expire, -$toExpire, $courseId, [
                    'remark' => "课次过期（来源流水 #{$lot['id']}，有效期至 {$lot['expires_at']}）",
                    'allowNegative' => true,
                    'sourceLedgerId' => $lot['id'],
                ]);

                $balance -= $toExpire;
                $expiredLots++;
                $expiredLessons += $toExpire;
            }

            return [
                'expired_lots' => $expiredLots,
                'expired_lessons' => $expiredLessons,
            ];
        });
    }

    /**
     * 入账有效期（credit_validity_months = 0 则永不过期）。
     */
    public function defaultExpiresAt(): ?string
    {
        $months = (int) config('edu.credit_validity_months');

        if ($months <= 0) {
            return null;
        }

        return today()->addMonthsNoOverflow($months)->toDateString();
    }
}
