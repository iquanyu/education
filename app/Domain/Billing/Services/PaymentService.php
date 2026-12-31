<?php

namespace App\Domain\Billing\Services;

use App\Domain\Billing\Data\BillingMode;
use App\Domain\Billing\Data\LedgerType;
use App\Domain\Billing\Data\PaymentMethod;
use App\Domain\Billing\Data\PaymentStatus;
use App\Domain\Billing\Models\DiscountRule;
use App\Domain\Billing\Models\Payment;
use App\Domain\Billing\Models\PaymentRefund;
use App\Domain\Billing\Services\Installments\InstallmentService;
use App\Domain\Catalog\Data\CourseStatus;
use App\Domain\Catalog\Models\Course;
use App\Domain\Enrollment\Data\EnrollmentStatus;
use App\Domain\Enrollment\Data\PaymentStatus as EnrollmentPaymentStatus;
use App\Domain\Enrollment\Models\Enrollment;
use App\Domain\Operations\Models\OperationLog;
use App\Domain\Operations\Services\OperationLogService;
use App\Domain\Scheduling\Models\CourseClass;
use App\Domain\Student\Models\Student;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * 缴费写侧（老仓 PaymentService::createPaidPayment 移植）。
 *
 * full 走 anchorQuote（手改课次封顶锚点应收，部分缴费不继承余额抵扣）；
 * lessons 直收 N 节（不跑锚点、不用余额抵减）；有未结清月缴计划禁止整期缴清；
 * 幂等防连点 8 秒 cache；缴费入账 purchase 流水 + 报名置 paid。
 */
class PaymentService
{
    public function __construct(
        protected QuotingService $quotes,
        protected CreditLedgerService $credits,
        protected DiscountService $discounts,
        protected InstallmentService $installments,
    ) {}

    /**
     * 缴费创建校验规则。
     *
     * @return array<string, array<int, string|Rule>>
     */
    public static function createRules(): array
    {
        return [
            'student_id' => ['required', 'integer', 'exists:students,id'],
            'course_class_id' => ['required', 'integer', 'exists:course_classes,id'],
            'billing_mode' => ['required', Rule::in(['full', 'lessons'])],
            'package_lessons' => ['required', 'integer', 'min:0'],
            'unit_price' => ['required', 'numeric', 'min:0'],
            'payment_method' => ['required', Rule::in(['cash', 'wechat', 'alipay', 'bank'])],
            'payment_date' => ['required', 'date'],
            'discount_rule_id' => ['nullable', 'integer', 'exists:discount_rules,id'],
            'final_amount' => ['nullable', 'numeric', 'min:0'],
            'transaction_no' => ['nullable', 'string', 'max:64'],
            'remark' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * 创建已收款缴费单（老仓 createPaidPayment）。
     *
     * @param  array<string, mixed>  $validated
     */
    public function createPaidPayment(
        array $validated,
        bool $useLessonCredit = true,
        bool $overrideAmount = false,
        ?User $actor = null,
    ): Payment {
        $enrollment = Enrollment::query()
            ->where('student_id', $validated['student_id'])
            ->where('course_class_id', $validated['course_class_id'])
            ->first();

        if ($enrollment === null) {
            throw ValidationException::withMessages([
                'student_id' => '该学员未报名此班级，无法缴费',
            ]);
        }

        // 老仓对 payment_status 原始串另有防御性校验；新仓 enum cast 已结构化限定四值，无需重复

        $student = Student::query()->findOrFail((int) $validated['student_id']);
        $courseClass = CourseClass::with('course:id,lesson_price,total_lessons,status')
            ->findOrFail((int) $validated['course_class_id']);

        if ($courseClass->course->status === CourseStatus::Finished) {
            // 定向放宽：课程结课时的欠课结算单不代收（先清账再结课，老仓
            // 学员结课口径），结课后欠款留在课次账负余额走欠费名单催缴——
            // 仅允许「结清欠课」的收款（anchorQuote 对结课班级自然算出欠课）
            $owedLessons = max(0, -$this->credits->balanceFor($student->id, (int) $courseClass->course_id));

            if ($owedLessons === 0) {
                throw ValidationException::withMessages([
                    'course_class_id' => '课程已结课，不能再缴费',
                ]);
            }
        }

        // 有未结清月缴计划禁止整期缴清（老仓同款防线）
        if ($this->installments->hasOpenPlan((int) $validated['student_id'], (int) $validated['course_class_id'])) {
            throw ValidationException::withMessages([
                'student_id' => '该报名已有未结清月缴计划，请先按月登记收款或取消计划后再一次缴清。',
            ]);
        }

        $unitPrice = Money::round($validated['unit_price']);
        $requestedPackage = max(0, (int) $validated['package_lessons']);
        $billingMode = BillingMode::from((string) $validated['billing_mode']);
        $courseId = (int) $courseClass->course_id;
        $listAmount = 0.0;

        if ($billingMode === BillingMode::Lessons) {
            $billableLessons = max(1, $requestedPackage);
            $lessonsCredited = 0;
            $quoteOriginal = Money::multiply($billableLessons, $unitPrice);
            $listAmount = $quoteOriginal;
            $packageLessons = $billableLessons;
        } else {
            $anchor = $this->quotes->anchorQuote(
                $student,
                $courseClass,
                (string) $validated['payment_date'],
                $unitPrice,
                $useLessonCredit,
            );
            // 手改课次上限：不超过锚点应收（先交部分课次）
            $billableLessons = min($anchor['billable_lessons'], $requestedPackage);
            $lessonsCredited = $billableLessons === $anchor['billable_lessons']
                ? $anchor['lessons_credited']
                : 0;
            $quoteOriginal = Money::multiply($billableLessons, $unitPrice);
            $listAmount = (float) $anchor['list_amount'];
            $packageLessons = max($requestedPackage, $anchor['package_lessons']);

            if ($billableLessons === 0 && ! $overrideAmount) {
                throw ValidationException::withMessages([
                    'package_lessons' => '本课课次已够，不必缴费。要多买请提高目标课次，或改用「购买课次」。',
                ]);
            }
        }

        $studentDiscount = $this->discounts->findActiveStudentDiscount(
            (int) $student->id,
            (int) $courseClass->id,
        );

        if ($studentDiscount !== null) {
            $discountInfo = $this->discounts->calculateFromStudentDiscount(
                $quoteOriginal,
                $studentDiscount,
                $listAmount,
            );
        } else {
            $discountInfo = $this->discounts->calculate(
                $quoteOriginal,
                (int) ($validated['discount_rule_id'] ?? 0),
                $courseClass,
                $listAmount,
            );
        }

        $finalAmount = $overrideAmount && array_key_exists('final_amount', $validated) && $validated['final_amount'] !== null
            ? Money::round($validated['final_amount'])
            : Money::round($discountInfo['final_amount']);

        if ($overrideAmount && $billableLessons > 0 && $finalAmount <= 0) {
            throw ValidationException::withMessages([
                'final_amount' => '手改实收金额必须大于 0',
            ]);
        }

        // 幂等防连点（业务校验通过后再防；键含缴费日，退费后改日重缴不受影响）
        $cacheKey = sprintf(
            'payment:idempotency:%d:%d:%d:%s:%s:%s',
            (int) $validated['student_id'],
            (int) $validated['course_class_id'],
            $billableLessons,
            (string) $finalAmount,
            (string) $validated['payment_date'],
            (string) $validated['payment_method'],
        );

        if (cache()->has($cacheKey)) {
            throw ValidationException::withMessages([
                'student_id' => '请勿重复提交缴费，稍后再试',
            ]);
        }

        cache()->put($cacheKey, true, now()->addSeconds(8));

        $remark = $validated['remark'] ?? null;

        if ($studentDiscount !== null) {
            $personalNote = $studentDiscount->discount_note !== null && $studentDiscount->discount_note !== ''
                ? "学员优惠：{$studentDiscount->discount_note}"
                : '已套用学员个人优惠';
            $remark = $remark !== null && $remark !== '' ? "{$remark}；{$personalNote}" : $personalNote;
        }

        $paymentPayload = [
            'student_id' => $student->id,
            'course_class_id' => $courseClass->id,
            'course_id' => $courseId,
            'package_lessons' => $packageLessons,
            'lessons_purchased' => $billableLessons,
            'lessons_credited' => $lessonsCredited,
            'unit_price' => $unitPrice,
            'original_amount' => $discountInfo['original_amount'],
            'discount_type' => $discountInfo['discount_type'],
            'discount_value' => $discountInfo['discount_value'] ?? 0,
            'discount_amount' => $discountInfo['discount_amount'],
            'final_amount' => $finalAmount,
            'discount_rule_id' => $discountInfo['discount_rule_id'] ?? null,
            'payment_method' => $validated['payment_method'],
            'transaction_no' => filled($validated['transaction_no'] ?? null)
                ? trim((string) $validated['transaction_no'])
                : null,
            'payment_date' => $validated['payment_date'],
            'status' => PaymentStatus::Paid->value,
            'billing_mode' => $billingMode->value,
            'remark' => $remark,
            'created_by' => $actor?->id,
            'updated_by' => $actor?->id,
        ];

        try {
            $payment = DB::transaction(function () use ($paymentPayload, $enrollment, $student, $billableLessons, $actor, $courseId) {
                // 试听报名：缴费即确认（trial → pending_payment + confirmed_at）
                if ($enrollment->payment_status === EnrollmentPaymentStatus::Trial) {
                    $enrollment->update([
                        'payment_status' => EnrollmentPaymentStatus::PendingPayment->value,
                        'confirmed_at' => today(),
                        'due_date' => null,
                    ]);
                }

                $payment = Payment::query()->create($paymentPayload);

                if ($paymentPayload['discount_rule_id'] !== null) {
                    DiscountRule::query()
                        ->whereKey($paymentPayload['discount_rule_id'])
                        ->increment('used_count');
                }

                $this->credits->applyDelta($student, LedgerType::Purchase, $billableLessons, $courseId, [
                    'courseClassId' => $payment->course_class_id,
                    'paymentId' => $payment->id,
                    'remark' => "缴费购买 {$billableLessons} 课次",
                    'createdBy' => $actor?->id,
                    'expiresAt' => $this->credits->defaultExpiresAt(),
                ]);

                $enrollment->update([
                    'payment_status' => EnrollmentPaymentStatus::Paid->value,
                    'due_date' => null,
                ]);

                return $payment;
            });
        } catch (\InvalidArgumentException $e) {
            throw ValidationException::withMessages([
                'package_lessons' => $e->getMessage(),
            ]);
        }

        // 资金写操作统一升版财务报表缓存
        FinancialStatsService::forgetReportCache();

        OperationLogService::logCreate(
            OperationLog::MODULE_BILLING,
            "「{$student->name}」缴费 ¥{$payment->final_amount}（{$payment->billing_mode->value}）",
            $payment,
        );

        return $payment;
    }

    /**
     * 退费（老仓 PaymentService::refundPayment 移植）：三层封顶报价 +
     * lot 扣回 + 月缴重开/整期取消 + 报名状态同步。
     *
     * @param  array{remove_from_class?: bool, remark?: string|null, refund_method?: string|null, refund_date?: string|null}  $validated
     */
    public function refundPayment(Payment $payment, array $validated, ?User $actor = null): Payment
    {
        // 课程结课防线（Phase 7 切片 5）：结课课程上的退费全拒（余额走结课余额台账）
        // value() 带 enum cast 返回枚举实例，须解包再比字符串
        $courseStatus = Course::query()->whereKey($payment->course_id)->value('status');
        $courseStatusValue = $courseStatus instanceof CourseStatus ? $courseStatus->value : $courseStatus;
        if ($courseStatusValue === CourseStatus::Finished->value) {
            throw ValidationException::withMessages([
                'payment' => '课程已结课，退费请走结课余额台账',
            ]);
        }

        $removeFromClass = (bool) ($validated['remove_from_class'] ?? false);
        $refundRemark = trim((string) ($validated['remark'] ?? ''));
        $refundMethod = $validated['refund_method'] ?? null;
        $refundDate = $validated['refund_date'] ?? null;

        $refunded = DB::transaction(function () use ($payment, $removeFromClass, $refundRemark, $refundMethod, $refundDate, $actor) {
            $locked = Payment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== PaymentStatus::Paid) {
                throw ValidationException::withMessages([
                    'payment' => '仅已缴费记录可以退费',
                ]);
            }

            $quote = $this->credits->refundQuote($locked);

            if ($quote['refund_amount'] <= 0) {
                throw ValidationException::withMessages([
                    'payment' => '该笔缴费已消耗完，无可退金额',
                ]);
            }

            $resolvedMethod = $refundMethod !== null && PaymentMethod::tryFrom($refundMethod) !== null
                ? $refundMethod
                : $locked->payment_method->value;
            $resolvedDate = $refundDate ?: today()->toDateString();

            $refundTag = '[退费 '.$resolvedDate.']'
                .($removeFromClass ? ' 并移出班级' : '')
                ." 未上 {$quote['refundable_lessons']} 节（已上 {$quote['consumed']}）实退 ¥{$quote['refund_amount']}";
            $remarkParts = array_filter([
                $locked->remark,
                $refundTag.($refundRemark !== '' ? ' '.$refundRemark : ''),
            ]);

            $locked->update([
                'status' => PaymentStatus::Refunded->value,
                'refunded_amount' => $quote['refund_amount'],
                'remark' => implode("\n", $remarkParts),
            ]);

            $refund = PaymentRefund::query()->create([
                'voucher_no' => 'PENDING',
                'payment_id' => $locked->id,
                'source_type' => 'payment',
                'student_id' => $locked->student_id,
                'course_class_id' => $locked->course_class_id,
                'course_id' => $locked->course_id,
                'amount' => $quote['refund_amount'],
                'refundable_lessons' => (int) $quote['refundable_lessons'],
                'consumed_lessons' => (int) $quote['consumed'],
                'refund_method' => $resolvedMethod,
                'refund_date' => $resolvedDate,
                'remove_from_class' => $removeFromClass,
                'remark' => $refundRemark !== '' ? $refundRemark : null,
                'created_by' => $actor?->id,
            ]);
            $refund->forceFill([
                'voucher_no' => PaymentRefund::makeVoucherNo((int) $refund->id),
            ])->save();

            if ($locked->discount_rule_id !== null) {
                DiscountRule::query()
                    ->whereKey($locked->discount_rule_id)
                    ->where('used_count', '>', 0)
                    ->decrement('used_count');
            }

            $student = Student::query()->findOrFail($locked->student_id);

            $this->credits->reversePurchase($student, $locked, $actor?->id, (int) $quote['refundable_lessons']);

            $reopenedMonthly = $this->installments->reopenAfterRefund($locked);

            if ($reopenedMonthly === null && (int) $locked->lessons_purchased > 0) {
                $this->installments->cancelOpenInstallments((int) $locked->student_id, (int) $locked->course_class_id);
            }

            if ($removeFromClass) {
                $this->installments->cancelOpenInstallments((int) $locked->student_id, (int) $locked->course_class_id);

                Enrollment::query()
                    ->where('student_id', $locked->student_id)
                    ->where('course_class_id', $locked->course_class_id)
                    ->where('status', EnrollmentStatus::Active)
                    ->update(['status' => EnrollmentStatus::Dropped->value, 'dropped_at' => today()]);
            } elseif ($reopenedMonthly !== null) {
                // 月缴实收退费：该期重回待付，报名保持 paid（仍有计划）
                Enrollment::query()
                    ->where('student_id', $locked->student_id)
                    ->where('course_class_id', $locked->course_class_id)
                    ->where('status', EnrollmentStatus::Active)
                    ->update([
                        'payment_status' => EnrollmentPaymentStatus::Paid->value,
                        'due_date' => null,
                    ]);
            } else {
                Enrollment::query()
                    ->where('student_id', $locked->student_id)
                    ->where('course_class_id', $locked->course_class_id)
                    ->where('status', EnrollmentStatus::Active)
                    ->whereIn('payment_status', ['paid', 'overdue', 'pending_payment'])
                    ->update([
                        'payment_status' => EnrollmentPaymentStatus::PendingPayment->value,
                        'due_date' => null,
                    ]);

                $this->credits->syncEnrollmentPaymentStatusAfterBalanceChange(
                    $student,
                    (int) $locked->course_class_id,
                    (int) $locked->course_id,
                    $this->installments,
                );
            }

            return $locked->fresh() ?? $locked;
        });

        FinancialStatsService::forgetReportCache();

        OperationLogService::log(
            OperationLog::MODULE_BILLING,
            OperationLog::ACTION_REFUND,
            "「{$payment->student->name}」退费 ¥{$refunded->refunded_amount}",
            $payment->getMorphClass(),
            $payment->id,
        );

        return $refunded;
    }

    /**
     * 结课不续：按已上课次收款（没有欠课则不收款），报名改为已结课。
     * 不走 anchorQuote，避免按整包收费。月缴走 finalizeForSettlement（不代收当月）。
     *
     * @param  'carry'|'refund'  $prepaidDisposition  预收正余额：结转下期或按折后单价退费（§2.7）
     * @param  bool  $writeCarryMarker  写结转流水；课程结课传 false——正余额走结课余额台账留痕（Phase 7 切片 5 接线）
     */
    public function settleAndFinish(
        Student $student,
        CourseClass $courseClass,
        ?User $actor = null,
        string $prepaidDisposition = 'carry',
        bool $requireCurrentMonthPaid = false,
        bool $writeCarryMarker = true,
    ): ?Payment {
        $settled = DB::transaction(function () use ($student, $courseClass, $actor, $prepaidDisposition, $requireCurrentMonthPaid, $writeCarryMarker) {
            $enrollment = Enrollment::query()
                ->where('student_id', $student->id)
                ->where('course_class_id', $courseClass->id)
                ->lockForUpdate()
                ->first();

            if ($enrollment === null) {
                throw ValidationException::withMessages([
                    'student' => '学员不在该班级',
                ]);
            }

            if ($enrollment->status !== EnrollmentStatus::Active) {
                throw ValidationException::withMessages([
                    'student' => '该报名已结束，不能再结课',
                ]);
            }

            $courseClass->loadMissing('course:id,lesson_price,status');
            $unitPrice = Money::round((float) ($courseClass->course->lesson_price ?? 0));

            $monthlyResult = $this->installments->finalizeForSettlement(
                $student,
                $courseClass,
                $actor,
                $requireCurrentMonthPaid,
            );

            $quote = [
                'billable_lessons' => 0,
                'original_amount' => 0.0,
            ];
            $payment = $monthlyResult['payment_id'] !== null
                ? Payment::query()->find($monthlyResult['payment_id'])
                : null;

            if (! $monthlyResult['is_monthly']) {
                $courseCredit = $this->credits->balanceFor($student->id, (int) $courseClass->course_id);
                $attended = max(0, -$courseCredit);

                if ($attended > 0) {
                    $quote = [
                        'billable_lessons' => $attended,
                        'original_amount' => Money::multiply($attended, $unitPrice),
                    ];

                    $payment = Payment::query()->create([
                        'student_id' => $student->id,
                        'course_class_id' => $courseClass->id,
                        'course_id' => $courseClass->course_id,
                        'package_lessons' => $attended,
                        'lessons_purchased' => $attended,
                        'lessons_credited' => 0,
                        'unit_price' => $unitPrice,
                        'original_amount' => $quote['original_amount'],
                        'discount_type' => 'none',
                        'discount_amount' => 0,
                        'final_amount' => $quote['original_amount'],
                        'payment_method' => PaymentMethod::Cash->value,
                        'payment_date' => today()->toDateString(),
                        'status' => PaymentStatus::Paid->value,
                        'billing_mode' => BillingMode::Full->value,
                        'remark' => '结课结算',
                        'created_by' => $actor?->id,
                        'updated_by' => $actor?->id,
                    ]);

                    $this->credits->applyDelta($student, LedgerType::Purchase, $attended, (int) $courseClass->course_id, [
                        'courseClassId' => $courseClass->id,
                        'paymentId' => $payment->id,
                        'remark' => "结课结算入账 {$attended} 课次",
                        'createdBy' => $actor?->id,
                        'expiresAt' => $this->credits->defaultExpiresAt(),
                    ]);
                }
            }

            $prepaid = $this->credits->prepaidLeaveSettlement($student, $courseClass);

            if ($prepaidDisposition === 'refund' && $prepaid['positive_balance'] > 0) {
                // 退清本课程全部正余额：现金部分逐笔出退款凭证（按缴费先后）
                foreach ($prepaid['refunds'] as $item) {
                    $refundTarget = Payment::query()->whereKey($item['payment_id'])->firstOrFail();

                    $this->refundPayment($refundTarget, [
                        'remove_from_class' => false,
                        'remark' => '结课退未上预收课次（§2.7）',
                    ], $actor);
                }

                // 退完现金后仍剩的非现金余额（补录、结转补录）没有对应实收，冲正作废不出凭证
                $residual = $this->credits->balanceFor($student->id, (int) $courseClass->course_id);

                if ($residual > 0) {
                    $this->credits->recordFinishReduction(
                        $student,
                        $courseClass,
                        $residual,
                        LedgerType::Adjust,
                        null,
                        null,
                        $actor?->id,
                        '结课退费：非现金余额冲正作废',
                    );
                }
            } elseif ($prepaidDisposition === 'carry' && $prepaid['carry_lessons'] > 0 && $writeCarryMarker) {
                // 课程结课（writeCarryMarker=false）由结课余额台账留痕（Phase 7 切片 5 接线）
                $this->credits->recordPrepaidLeaveCarry(
                    $student,
                    $courseClass,
                    $prepaid['carry_lessons'],
                    $actor?->id,
                );
            }

            $enrollment->update([
                'status' => EnrollmentStatus::Finished->value,
                'payment_status' => EnrollmentPaymentStatus::Paid->value,
                'due_date' => null,
            ]);

            return $payment;
        });

        FinancialStatsService::forgetReportCache();

        return $settled;
    }
}
