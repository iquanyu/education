<?php

namespace App\Domain\Billing\Services;

use App\Domain\Billing\Models\Payment;
use App\Domain\Catalog\Data\CourseStatus;
use App\Domain\Catalog\Models\Course;
use App\Domain\Enrollment\Models\Enrollment;
use App\Domain\Student\Models\Student;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * 补录课次（老仓 StudentQueryService::storeOpeningCredit 移植到计费域）。
 *
 * 语义：记一笔已缴·购买课次（支付方式=课次结转），计入 already_covered、
 * 不计现金日报；补录是系统上线前的实收，金额计可退（2027-01-01 拍板）；
 * 金额模式按单价向下取整折课次，余数留痕备注。
 */
class OpeningCreditService
{
    /**
     * 报名缴费状态优先级：欠费 > 待缴 > 试听 > 已缴（同级取最近报名）。
     */
    protected const PAYMENT_STATUS_PRIORITY = [
        'overdue' => 0,
        'pending_payment' => 1,
        'trial' => 2,
        'paid' => 3,
    ];

    public function __construct(
        protected PaymentService $payments,
    ) {}

    /**
     * 课次模式：课次直接给定，金额 = 课次 × 课程挂牌单价。
     */
    public function storeByLessons(
        Student $student,
        int $courseId,
        int $lessons,
        string $remark,
        string $paymentDate,
        ?User $actor = null,
    ): Payment {
        $this->assertCourseNotFinished($courseId);
        $courseUnitPrice = $this->courseUnitPrice($courseId);
        $unitPrice = $courseUnitPrice > 0 ? $courseUnitPrice : 1.0;
        $finalAmount = Money::round(Money::multiply($lessons, $unitPrice));

        return $this->store($student, $courseId, $lessons, $remark, $finalAmount, $unitPrice, $paymentDate, $actor);
    }

    /**
     * 金额模式：finalAmount 直接采用录入金额，课次 = floor(金额 ÷ 单价)。
     *
     * @return array{payment: Payment, lessons: int, remainder: float}
     */
    public function storeByAmount(
        Student $student,
        int $courseId,
        float $amount,
        float $unitPrice,
        string $remark,
        string $paymentDate,
        ?User $actor = null,
    ): array {
        $finalAmount = Money::round($amount);
        $lessons = (int) floor(Money::divide($finalAmount, $unitPrice));
        $remainder = Money::round(Money::subtract($finalAmount, Money::multiply($lessons, $unitPrice)));

        if ($lessons <= 0) {
            throw ValidationException::withMessages([
                'amount' => ['换算后课次为 0，请检查金额与单价'],
            ]);
        }

        if ($remainder > 0) {
            $remark .= "（金额换算余数 {$remainder} 元未折算课次）";
        }

        return [
            'payment' => $this->store($student, $courseId, $lessons, $remark, $finalAmount, $unitPrice, $paymentDate, $actor),
            'lessons' => $lessons,
            'remainder' => $remainder,
        ];
    }

    protected function store(
        Student $student,
        int $courseId,
        int $lessons,
        string $remark,
        float $finalAmount,
        float $unitPrice,
        string $paymentDate,
        ?User $actor,
    ): Payment {
        if ($finalAmount <= 0) {
            throw ValidationException::withMessages([
                'lessons' => ['结转金额必须大于 0，请检查课程单价或改用金额模式'],
            ]);
        }

        $courseClassId = $this->resolveActiveClassIdForCourse((int) $student->id, $courseId);

        if ($courseClassId === null) {
            throw ValidationException::withMessages([
                'course_id' => '该学员没有本课的活跃报名，请先报名班级后再补录。',
            ]);
        }

        return $this->payments->createPaidPayment(
            [
                'student_id' => (int) $student->id,
                'course_class_id' => $courseClassId,
                'package_lessons' => $lessons,
                'unit_price' => $unitPrice,
                'payment_method' => 'carry',
                'payment_date' => $paymentDate,
                'billing_mode' => 'lessons',
                'final_amount' => $finalAmount,
                'remark' => '补录结转：'.$remark,
                'transaction_no' => null,
                'discount_rule_id' => null,
            ],
            useLessonCredit: false,
            overrideAmount: true,
            actor: $actor,
        );
    }

    protected function courseUnitPrice(int $courseId): float
    {
        $price = DB::table('courses')->where('id', $courseId)->value('lesson_price');

        return (float) ($price ?? 0);
    }

    /**
     * 活跃报名班级：欠费优先，同级取最近报名（老仓 resolveActiveClassIdForCourse）。
     */
    protected function resolveActiveClassIdForCourse(int $studentId, int $courseId): ?int
    {
        $rows = Enrollment::query()
            ->join('course_classes', 'course_classes.id', '=', 'enrollments.course_class_id')
            ->where('enrollments.student_id', $studentId)
            ->where('course_classes.course_id', $courseId)
            ->where('enrollments.status', 'active')
            ->get([
                'enrollments.course_class_id',
                'enrollments.payment_status',
                'enrollments.enrolled_at',
            ]);

        $row = $rows->sortBy([
            fn (Enrollment $item) => self::PAYMENT_STATUS_PRIORITY[$item->payment_status->value],
            fn (Enrollment $item) => sprintf('%s-%010d', $item->enrolled_at?->format('Y-m-d') ?? '', -1 * (int) $item->course_class_id),
        ])->first();

        return $row !== null ? (int) $row->course_class_id : null;
    }

    /**
     * 课程结课防线（Phase 7 切片 5）：结课课程不能补录课次。
     */
    protected function assertCourseNotFinished(int $courseId): void
    {
        $status = Course::query()->whereKey($courseId)->value('status');

        // value() 带 enum cast 返回枚举实例，须解包再比字符串
        $statusValue = $status instanceof CourseStatus ? $status->value : $status;
        if ($statusValue === CourseStatus::Finished->value) {
            throw ValidationException::withMessages([
                'course' => '课程已结课，不能补录课次',
            ]);
        }
    }
}
