<?php

namespace App\Domain\Billing\Services;

use App\Domain\Billing\Models\Payment;
use App\Domain\Catalog\Data\CourseStatus;
use App\Domain\Catalog\Models\Course;
use App\Domain\Enrollment\Data\EnrollmentStatus;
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
 *
 * 结课定向放宽（2027-01-01 拍板）：结课课程上仅允许欠费学员补录抵欠
 * （课次 ≤ 欠费节数，不能补成正余额——保护结课台账不被注入可退现金）。
 * 场景：老仓上一期遗留课次尚未入账，学员在新仓只有已结课的报名，
 * 家长结账 = 补录遗留 + 实缴差额，不必等下一期课程建立。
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
        protected CreditLedgerService $credits,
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
        $this->assertCourseRecordable($student, $courseId, $lessons);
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

        $this->assertCourseRecordable($student, $courseId, $lessons);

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

        $courseClassId = $this->resolveClassIdForCourse(
            (int) $student->id,
            $courseId,
            $this->courseIsFinished($courseId)
                ? [EnrollmentStatus::Finished, EnrollmentStatus::Dropped]
                : [EnrollmentStatus::Active],
        );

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
     *
     * 结课课程放宽（2027-01-01）：老仓没有自动结课动作、报名永远 active，
     * 所以老仓结课后照样能补录；新仓结课会把报名置 finished，这里对结课
     * 课程放开到历史报名（finished/left），让「上期遗留课次抵欠费」走得通。
     *
     * @param  list<EnrollmentStatus>  $statuses
     */
    protected function resolveClassIdForCourse(int $studentId, int $courseId, array $statuses): ?int
    {
        $rows = Enrollment::query()
            ->join('course_classes', 'course_classes.id', '=', 'enrollments.course_class_id')
            ->where('enrollments.student_id', $studentId)
            ->where('course_classes.course_id', $courseId)
            ->whereIn('enrollments.status', array_map(fn (EnrollmentStatus $status) => $status->value, $statuses))
            ->get([
                'enrollments.course_class_id',
                'enrollments.payment_status',
                'enrollments.enrolled_at',
            ]);

        $row = $rows->sortBy([
            // payment_status enum 已结构化限定四值，无需 ?? 兜底
            fn (Enrollment $item) => self::PAYMENT_STATUS_PRIORITY[$item->payment_status->value],
            fn (Enrollment $item) => sprintf('%s-%010d', $item->enrolled_at?->format('Y-m-d') ?? '', -1 * (int) $item->course_class_id),
        ])->first();

        return $row !== null ? (int) $row->course_class_id : null;
    }

    /**
     * 补录防线（Phase 7 切片 5 + 2027-01-01 定向放宽）：
     * - 开课中课程：老仓口径不变，仅活跃报名可补录；
     * - 结课课程：仅欠费学员可补录抵欠，课次 ≤ 欠费节数（不能补成正余额，
     *   结课台账已封账，不能往里注入可退现金）；欠费清零后的多余遗留
     *   课次等下一期课程建立后再补录。
     */
    protected function assertCourseRecordable(Student $student, int $courseId, ?int $lessons): void
    {
        if (! $this->courseIsFinished($courseId)) {
            return;
        }

        $owedLessons = max(0, -(int) $this->credits->balanceFor((int) $student->id, $courseId));

        if ($owedLessons === 0) {
            throw ValidationException::withMessages([
                'course' => '课程已结课且学员无欠费，不能补录课次（遗留课次等下一期课程建立后再补录）',
            ]);
        }

        if ($lessons !== null && $lessons > $owedLessons) {
            throw ValidationException::withMessages([
                'lessons' => "学员欠费 {$owedLessons} 节，补录课次不能超过欠费（超出部分等下一期课程建立后再补录）",
            ]);
        }
    }

    protected function courseIsFinished(int $courseId): bool
    {
        // value() 带 enum cast 返回枚举实例，须解包再比字符串
        $status = Course::query()->whereKey($courseId)->value('status');

        return ($status instanceof CourseStatus ? $status->value : $status) === CourseStatus::Finished->value;
    }
}
