<?php

namespace App\Http\Controllers\Admin\Billing;

use App\Domain\Billing\Data\BillingMode;
use App\Domain\Billing\Data\LedgerType;
use App\Domain\Billing\Data\PaymentMethod;
use App\Domain\Billing\Data\PaymentStatus;
use App\Domain\Billing\Models\Payment;
use App\Domain\Billing\Models\PaymentInstallment;
use App\Domain\Billing\Models\StudentCreditLedger;
use App\Domain\Billing\Query\PaymentQuery;
use App\Domain\Billing\Services\CreditLedgerService;
use App\Domain\Billing\Services\DiscountService;
use App\Domain\Billing\Services\Installments\InstallmentService;
use App\Domain\Billing\Services\PaymentService;
use App\Domain\Billing\Services\QuotingService;
use App\Domain\Scheduling\Models\CourseClass;
use App\Domain\Student\Models\Student;
use App\Http\Controllers\Controller;
use App\Support\Money;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * 缴费单：创建（三步向导）、报价、可用优惠、月缴开通与收款。
 */
class PaymentController extends Controller
{
    public function __construct(
        protected PaymentService $payments,
        protected QuotingService $quotes,
        protected DiscountService $discounts,
        protected PaymentQuery $paymentQuery,
        protected CreditLedgerService $credits,
        protected InstallmentService $installments,
    ) {}

    /**
     * 报价（缴费页实时预览：full 走 anchorQuote，lessons 直收 N 节）。
     */
    public function quote(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'student_id' => ['required', 'integer', 'exists:students,id'],
            'course_class_id' => ['required', 'integer', 'exists:course_classes,id'],
            'billing_mode' => ['nullable', 'in:full,lessons'],
            'unit_price' => ['nullable', 'numeric', 'min:0'],
            'payment_date' => ['nullable', 'date'],
        ]);

        $student = Student::query()->findOrFail((int) $validated['student_id']);
        $courseClass = CourseClass::with('course:id,lesson_price,total_lessons,status')
            ->findOrFail((int) $validated['course_class_id']);

        $this->authorize('view', $courseClass);

        $unitPrice = isset($validated['unit_price'])
            ? (float) $validated['unit_price']
            : (float) ($courseClass->course->lesson_price ?? 0);

        if (($validated['billing_mode'] ?? 'full') === 'lessons') {
            $requested = max(1, (int) $request->query('package_lessons', '1'));
            $original = Money::multiply($requested, $unitPrice);

            return response()->json([
                'billing_mode' => 'lessons',
                'billable_lessons' => $requested,
                'lessons_credited' => 0,
                'original_amount' => $original,
                'unit_price' => $unitPrice,
            ]);
        }

        $anchor = $this->quotes->anchorQuote(
            $student,
            $courseClass,
            $validated['payment_date'] ?? today()->toDateString(),
            $unitPrice,
            (bool) $request->query('use_lesson_credit', '1'),
        );

        return response()->json([
            'billing_mode' => 'full',
            ...collect($anchor)->only([
                'past_attended', 'leave_before', 'unmarked_past', 'future_sched',
                'gross_lessons', 'credit_pos', 'already_covered',
                'billable_lessons', 'lessons_credited',
                'package_lessons', 'package_cap',
                'list_amount', 'original_amount', 'unit_price',
                'enrolled_at',
            ])->all(),
        ]);
    }

    /**
     * 可用优惠（公共规则试算 + 学员个人优惠）。
     */
    public function discounts(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'student_id' => ['required', 'integer', 'exists:students,id'],
            'course_class_id' => ['required', 'integer', 'exists:course_classes,id'],
            'amount' => ['required', 'numeric', 'min:0'],
            'list_amount' => ['nullable', 'numeric', 'min:0'],
        ]);

        $courseClass = CourseClass::query()->with('course:id,total_lessons,lesson_price')
            ->findOrFail((int) $validated['course_class_id']);
        $this->authorize('view', $courseClass);

        $original = (float) $validated['amount'];
        $list = isset($validated['list_amount']) ? (float) $validated['list_amount'] : null;

        $discounts = $this->discounts->applicableDiscounts($original, $courseClass, $list);

        $studentDiscount = $this->discounts->findActiveStudentDiscount(
            (int) $validated['student_id'],
            (int) $validated['course_class_id'],
        );

        $studentDiscountInfo = $studentDiscount !== null
            ? $this->discounts->calculateFromStudentDiscount($original, $studentDiscount, $list)
            : null;

        // 组装成向导可选项（负 id 前端专用：个人优惠不落 payments.discount_rule_id）
        $studentDiscountOption = null;

        if ($studentDiscount !== null) {
            $noteSuffix = $studentDiscount->discount_note !== null && $studentDiscount->discount_note !== ''
                ? "（{$studentDiscount->discount_note}）"
                : '';

            $studentDiscountOption = [
                'id' => -(int) $studentDiscount->id,
                'name' => '学员个人优惠'.$noteSuffix,
                'label' => DiscountService::describe($studentDiscount->discount_type, (float) $studentDiscount->discount_value),
                'original_amount' => (float) $studentDiscountInfo['original_amount'],
                'discount_amount' => (float) $studentDiscountInfo['discount_amount'],
                'final_amount' => (float) $studentDiscountInfo['final_amount'],
                'tax_base' => (string) $studentDiscountInfo['tax_base'],
                'is_personal' => true,
            ];
        }

        return response()->json([
            'discounts' => $discounts,
            'student_discount' => $studentDiscountOption,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $mode = (string) $request->input('billing_mode', 'full');

        if ($mode === 'monthly') {
            $validated = $request->validate([
                'student_id' => ['required', 'integer', 'exists:students,id'],
                'course_class_id' => ['required', 'integer', 'exists:course_classes,id'],
                'unit_price' => ['nullable', 'numeric', 'min:0'],
                'remark' => ['nullable', 'string', 'max:500'],
            ]);

            $courseClass = CourseClass::query()->findOrFail((int) $validated['course_class_id']);
            $this->authorize('view', $courseClass);

            if (! $request->user()->canManageOperations()) {
                abort(403, '缴费操作仅限管理员与教务');
            }

            $student = Student::query()->findOrFail((int) $validated['student_id']);

            $this->installments->openPlan(
                $student,
                $courseClass,
                isset($validated['unit_price']) ? (float) $validated['unit_price'] : null,
                $request->user(),
            );

            return redirect()
                ->to('/admin/billing/payments/create?'.http_build_query([
                    'student_id' => $student->id,
                    'course_class_id' => $courseClass->id,
                    'billing_mode' => 'monthly_collect',
                ]))
                ->with('toast', ['type' => 'success', 'message' => '月缴已开通，请登记收款']);
        }

        if ($mode === 'monthly_collect') {
            $validated = $request->validate([
                'student_id' => ['required', 'integer', 'exists:students,id'],
                'course_class_id' => ['required', 'integer', 'exists:course_classes,id'],
                'installment_id' => ['required', 'integer', 'exists:payment_installments,id'],
                'payment_method' => ['required', 'in:cash,wechat,alipay,bank'],
                'payment_date' => ['required', 'date'],
                'transaction_no' => ['nullable', 'string', 'max:64'],
                'amount' => ['nullable', 'numeric', 'min:0'],
                'lessons' => ['nullable', 'integer', 'min:0'],
                'remark' => ['nullable', 'string', 'max:500'],
            ]);

            $courseClass = CourseClass::query()->findOrFail((int) $validated['course_class_id']);
            $this->authorize('view', $courseClass);

            if (! $request->user()->canManageOperations()) {
                abort(403, '缴费操作仅限管理员与教务');
            }

            $installment = PaymentInstallment::query()->findOrFail((int) $validated['installment_id']);

            if ((int) $installment->student_id !== (int) $validated['student_id']
                || (int) $installment->course_class_id !== (int) $validated['course_class_id']) {
                abort(404);
            }

            // 结课缴清入口（course_finish=1 课程结课 / student_finish=1 学员结课）：当月未结束也须先收
            $allowCurrentMonth = $request->boolean('course_finish') || $request->boolean('student_finish');

            $this->installments->collect($installment, [
                'payment_method' => $validated['payment_method'],
                'payment_date' => $validated['payment_date'],
                'transaction_no' => $validated['transaction_no'] ?? null,
                'amount' => $validated['amount'] ?? null,
                'lessons' => $validated['lessons'] ?? null,
                'remark' => $validated['remark'] ?? null,
            ], $request->user(), $allowCurrentMonth);

            if ($allowCurrentMonth) {
                return $request->boolean('student_finish')
                    ? redirect()
                        ->route('admin.students.finish.show', $validated['student_id'])
                        ->with('toast', ['type' => 'success', 'message' => '月缴已缴清，请继续学员结课'])
                    : redirect()
                        ->route('admin.courses.finish.show', $courseClass->course_id)
                        ->with('toast', ['type' => 'success', 'message' => '月缴已缴清，请继续课程结课']);
            }

            return redirect()
                ->to("/admin/classes/{$courseClass->id}")
                ->with('toast', ['type' => 'success', 'message' => '月缴已登记收款，课次已入账']);
        }

        $validated = $request->validate(PaymentService::createRules());

        $courseClass = CourseClass::query()->findOrFail((int) $validated['course_class_id']);
        $this->authorize('view', $courseClass);

        if (! $request->user()->canManageOperations()) {
            abort(403, '缴费操作仅限管理员与教务');
        }

        $useLessonCredit = (bool) $request->boolean('use_lesson_credit', true);
        $overrideAmount = (bool) $request->boolean('override_amount', false);

        $payment = $this->payments->createPaidPayment($validated, $useLessonCredit, $overrideAmount, $request->user());

        // 落到缴费单详情（老仓跳班级页；新仓详情页有收据，缴费结果一目了然）
        return redirect()
            ->route('admin.billing.payments.show', $payment)
            ->with('toast', ['type' => 'success', 'message' => '缴费成功']);
    }

    /**
     * 缴费单列表（老仓 index 移植：状态/方式/日期段/学员关键字筛选）。
     */
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', Payment::class);

        return Inertia::render('billing/Payments/Index', [
            'payments' => $this->paymentQuery->paginate($request),
            'filters' => $request->only(['status', 'payment_method', 'date_from', 'date_to', 'keyword', 'course_class_id']),
            'statusOptions' => $this->paymentQuery->statusOptions(),
            'methodOptions' => $this->paymentQuery->methodOptions(),
        ]);
    }

    /**
     * 缴费三步向导入口（老仓 create 移植；月缴模式随切片 4 加入）。
     */
    public function create(Request $request): Response
    {
        $this->authorize('viewAny', Payment::class);

        $student = $request->filled('student_id')
            ? Student::query()->find((int) $request->input('student_id'))
            : null;

        $courseClass = $request->filled('course_class_id')
            ? CourseClass::with('course:id,name,lesson_price,total_lessons')->find((int) $request->input('course_class_id'))
            : null;

        $defaultUnitPrice = (float) ($courseClass?->course->lesson_price ?? 0);
        $packageCap = (int) ($courseClass?->course->total_lessons ?? 0);
        $lessonCredit = 0;
        $defaultPackage = 0;
        $hasOpenMonthly = false;
        $openMonthlyInstallments = [];
        $monthlyOpenPreview = null;

        // 首选轨道（老仓 BillingCreatePreference 口径）：结转补录不切换默认轨道；
        // 有未结清月缴计划强制切到月缴收款轨
        $requestedMode = (string) $request->input('billing_mode', '');
        $preferredBillingMode = in_array($requestedMode, ['full', 'lessons', 'monthly_collect'], true)
            ? $requestedMode
            : BillingMode::Full->value;
        $lastPaidMode = null;
        $lastLessonsPurchased = 0;

        if ($student !== null && $courseClass !== null) {
            $lessonCredit = $this->credits->balanceFor($student->id, (int) $courseClass->course_id);

            $lastPaid = Payment::query()
                ->where('student_id', $student->id)
                ->where('course_class_id', $courseClass->id)
                ->where('status', 'paid')
                ->where('payment_method', '!=', 'carry')
                ->orderByDesc('payment_date')
                ->orderByDesc('id')
                ->first(['billing_mode', 'lessons_purchased']);
            $lastPaidMode = $lastPaid?->billing_mode?->value;
            $lastLessonsPurchased = (int) ($lastPaid->lessons_purchased ?? 0);

            $hasOpenMonthly = $this->installments->hasOpenPlan($student->id, $courseClass->id);

            if ($hasOpenMonthly) {
                // 结课缴清模式当月未结束也须可收（requireCurrentMonthPaid 口径）
                $openMonthlyInstallments = $this->installments->openInstallmentsFor(
                    $student,
                    $courseClass,
                    $request->boolean('course_finish') || $request->boolean('student_finish'),
                );
            } else {
                $monthlyOpenPreview = $this->installments->previewOpenCollectable(
                    $student,
                    $courseClass,
                    $defaultUnitPrice,
                );
            }

            if (! in_array($requestedMode, ['full', 'lessons', 'monthly_collect'], true)) {
                $preferredBillingMode = $lastPaidMode === BillingMode::Lessons->value
                    ? BillingMode::Lessons->value
                    : BillingMode::Full->value;
            }

            if ($hasOpenMonthly && in_array($preferredBillingMode, [BillingMode::Full->value, BillingMode::Lessons->value], true)) {
                $preferredBillingMode = 'monthly_collect';
            }
        }

        if ($preferredBillingMode === BillingMode::Lessons->value) {
            $defaultPackage = ($lastPaidMode === BillingMode::Lessons->value && $lastLessonsPurchased > 0)
                ? $lastLessonsPurchased
                : ($courseClass !== null && $courseClass->course->total_lessons > 0
                    ? (int) $courseClass->course->total_lessons
                    : 10);

            $quote = [
                'billing_mode' => BillingMode::Lessons->value,
                'past_attended' => 0,
                'leave_before' => 0,
                'unmarked_past' => 0,
                'future_sched' => $defaultPackage,
                'already_covered' => 0,
                'credit_pos' => 0,
                'gross_lessons' => $defaultPackage,
                'billable_lessons' => $defaultPackage,
                'lessons_credited' => 0,
                'package_lessons' => $defaultPackage,
                'package_cap' => $packageCap,
                'list_amount' => Money::multiply($defaultPackage, $defaultUnitPrice),
                'original_amount' => Money::multiply($defaultPackage, $defaultUnitPrice),
                'unit_price' => $defaultUnitPrice,
                'enrolled_at' => null,
            ];
        } elseif ($student !== null && $courseClass !== null) {
            $quote = $this->quotes->anchorQuote($student, $courseClass, today()->toDateString(), $defaultUnitPrice);
            $defaultPackage = (int) $quote['billable_lessons'];
        } else {
            // 未选齐学员+班级：空骨架，前端选齐后调 quote API
            $quote = [
                'past_attended' => 0,
                'leave_before' => 0,
                'unmarked_past' => 0,
                'future_sched' => 0,
                'already_covered' => 0,
                'credit_pos' => 0,
                'gross_lessons' => 0,
                'billable_lessons' => 0,
                'lessons_credited' => 0,
                'package_lessons' => 0,
                'package_cap' => $packageCap,
                'list_amount' => Money::multiply($packageCap, $defaultUnitPrice),
                'original_amount' => 0.0,
                'unit_price' => $defaultUnitPrice,
                'enrolled_at' => null,
            ];
        }

        $studentDiscount = null;

        if ($student !== null && $courseClass !== null) {
            $activePersonal = $this->discounts->findActiveStudentDiscount($student->id, $courseClass->id);

            if ($activePersonal !== null) {
                $computed = $this->discounts->calculateFromStudentDiscount(
                    (float) $quote['original_amount'],
                    $activePersonal,
                    (float) $quote['list_amount'],
                );
                $studentDiscount = [
                    'id' => $activePersonal->id,
                    'discount_type' => $activePersonal->discount_type,
                    'discount_value' => (float) $activePersonal->discount_value,
                    'discount_note' => $activePersonal->discount_note,
                    'discount_amount' => (float) $computed['discount_amount'],
                    'final_amount' => (float) $computed['final_amount'],
                ];
            }
        }

        return Inertia::render('billing/Payments/Create', [
            'student' => $student !== null ? [
                'id' => $student->id,
                'name' => $student->name,
                'lesson_credit' => $lessonCredit,
            ] : null,
            'courseClass' => $courseClass !== null && $courseClass->course !== null ? [
                'id' => $courseClass->id,
                'name' => $courseClass->name,
                'start_time' => $courseClass->start_time,
                'end_time' => $courseClass->end_time,
                'course' => [
                    'id' => $courseClass->course->id,
                    'name' => $courseClass->course->name,
                    'lesson_price' => $defaultUnitPrice,
                    'total_lessons' => (int) $courseClass->course->total_lessons,
                ],
            ] : null,
            'quote' => $quote,
            'defaultPackageLessons' => $defaultPackage,
            'defaultUnitPrice' => $defaultUnitPrice,
            'studentDiscount' => $studentDiscount,
            'students' => Student::query()->orderBy('name')->get(['id', 'name']),
            'courseClasses' => CourseClass::query()
                ->with('course:id,name')
                ->orderBy('name')
                ->get()
                ->map(fn (CourseClass $class) => [
                    'id' => $class->id,
                    'name' => $class->course !== null ? $class->course->name.' - '.$class->name : $class->name,
                ])
                ->values()
                ->all(),
            'methodOptions' => collect(PaymentMethod::receivable())
                ->map(fn (PaymentMethod $method) => [
                    'value' => $method->value,
                    'label' => $method->label(),
                ])
                ->values()
                ->all(),
            'preferredBillingMode' => $preferredBillingMode,
            'courseFinish' => $request->boolean('course_finish'),
            'studentFinish' => $request->boolean('student_finish'),
            'hasOpenMonthly' => $hasOpenMonthly,
            'openMonthlyInstallments' => $openMonthlyInstallments,
            'monthlyOpenPreview' => $monthlyOpenPreview,
        ]);
    }

    /**
     * 缴费单详情（含退费报价：折后单价 × 剩余 lot 三层封顶）。
     */
    public function show(Payment $payment): Response
    {
        $this->authorize('viewAny', Payment::class);

        $detail = $this->paymentQuery->detail($payment);
        $canRefund = $payment->status === PaymentStatus::Paid
            && $payment->billing_mode !== BillingMode::Monthly;

        $refundQuote = $canRefund ? $this->credits->refundQuote($payment) : null;

        // 课次去向：本单入账/已耗/剩余（月缴单也可看，只是无可退）
        if ($refundQuote !== null) {
            $lessonSummary = [
                'credited' => (int) $refundQuote['credited'],
                'consumed' => (int) $refundQuote['consumed'],
                'remaining' => (int) $refundQuote['refundable_lessons'],
                'refund_amount' => (float) $refundQuote['refund_amount'],
            ];
        } else {
            $credited = (int) StudentCreditLedger::query()
                ->where('student_id', $payment->student_id)
                ->where('course_id', $payment->course_id)
                ->whereIn('type', [LedgerType::Purchase, LedgerType::Opening, LedgerType::Carry])
                ->where('payment_id', $payment->id)
                ->sum('lessons_delta');

            $lessonSummary = [
                'credited' => max(0, $credited),
                'consumed' => 0,
                'remaining' => max(0, $credited),
                'refund_amount' => 0.0,
            ];
        }

        // 课次流水时间线：该学员该课程的全部账目（从头到尾）
        $timeline = StudentCreditLedger::query()
            ->where('student_id', $payment->student_id)
            ->where('course_id', $payment->course_id)
            ->orderBy('id')
            ->get(['id', 'type', 'lessons_delta', 'remark', 'payment_id', 'created_at'])
            ->map(fn (StudentCreditLedger $row): array => [
                'id' => (int) $row->id,
                'type' => $row->type->value,
                'type_label' => $row->type->label(),
                'lessons_delta' => (int) $row->lessons_delta,
                'remark' => $row->remark,
                'is_this_payment' => $row->payment_id !== null && (int) $row->payment_id === (int) $payment->id,
                'created_at' => $row->created_at->format('Y-m-d H:i'),
            ])
            ->values()
            ->all();

        return Inertia::render('billing/Payments/Show', [
            'payment' => $detail,
            'canRefund' => $canRefund,
            'refundQuote' => $refundQuote,
            'lessonSummary' => $lessonSummary,
            'lessonTimeline' => $timeline,
        ]);
    }

    /**
     * 退费（remove_from_class 可选；月缴实收退费自动重开该期）。
     */
    public function refund(Request $request, Payment $payment): RedirectResponse
    {
        $this->authorize('viewAny', Payment::class);

        if (! $request->user()->canManageOperations()) {
            abort(403, '退费操作仅限管理员与教务');
        }

        $validated = $request->validate([
            'remove_from_class' => ['nullable', 'boolean'],
            'remark' => ['nullable', 'string', 'max:500'],
            'refund_method' => ['nullable', 'in:cash,wechat,alipay,bank'],
            'refund_date' => ['nullable', 'date'],
        ]);

        $this->payments->refundPayment($payment, $validated, $request->user());

        return back()->with('toast', ['type' => 'success', 'message' => '退费成功']);
    }

    /**
     * 单人结课结算（月缴 finalize 不代收当月；非月缴只收欠课；预收结转/退费）。
     */
    public function settleStudent(Request $request, Student $student, CourseClass $courseClass): RedirectResponse
    {
        $this->authorize('view', $courseClass);

        if (! $request->user()->canManageOperations()) {
            abort(403, '结算操作仅限管理员与教务');
        }

        $validated = $request->validate([
            'prepaid_disposition' => ['nullable', 'in:carry,refund'],
        ]);

        $disposition = ($validated['prepaid_disposition'] ?? 'carry') === 'refund' ? 'refund' : 'carry';

        $this->payments->settleAndFinish(
            $student,
            $courseClass,
            $request->user(),
            $disposition,
        );

        return back()->with('toast', ['type' => 'success', 'message' => '结算完成，报名已结课']);
    }
}
