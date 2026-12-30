<?php

namespace App\Domain\Billing\Services;

use App\Domain\Billing\Data\BillingMode;
use App\Domain\Billing\Data\LedgerType;
use App\Domain\Billing\Data\PaymentStatus;
use App\Domain\Billing\Models\DiscountRule;
use App\Domain\Billing\Models\Payment;
use App\Domain\Billing\Services\Installments\InstallmentService;
use App\Domain\Catalog\Data\CourseStatus;
use App\Domain\Enrollment\Data\PaymentStatus as EnrollmentPaymentStatus;
use App\Domain\Enrollment\Models\Enrollment;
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
            throw ValidationException::withMessages([
                'course_class_id' => '课程已结课，不能再缴费',
            ]);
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
            return DB::transaction(function () use ($paymentPayload, $enrollment, $student, $billableLessons, $actor, $courseId) {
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
    }
}
