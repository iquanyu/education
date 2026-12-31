<?php

use App\Domain\Access\Data\UserRole;
use App\Domain\Attendance\Data\AttendanceStatus;
use App\Domain\Attendance\Models\AttendanceRecord;
use App\Domain\Billing\Data\BillingMode;
use App\Domain\Billing\Data\InstallmentStatus;
use App\Domain\Billing\Data\LedgerType;
use App\Domain\Billing\Models\Payment;
use App\Domain\Billing\Models\PaymentInstallment;
use App\Domain\Billing\Services\CreditLedgerService;
use App\Domain\Billing\Services\Installments\InstallmentService;
use App\Domain\Catalog\Models\Course;
use App\Domain\Enrollment\Data\PaymentStatus as EnrollmentPaymentStatus;
use App\Domain\Enrollment\Models\Enrollment;
use App\Domain\Scheduling\Models\CourseClass;
use App\Domain\Student\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->admin = User::factory()->role(UserRole::Admin)->create();
});

/**
 * 老仓 Wave3 月缴场景基座：春季班 3-6 月（2026-03-07/14/21、04-04、05-02、06-06 共 6 节）× ¥100。
 */
function springTermClass(Course $course): CourseClass
{
    return CourseClass::create([
        'course_id' => $course->id,
        'name' => '春季月缴班',
        'start_time' => '09:00',
        'end_time' => '10:30',
        'max_students' => 30,
        'class_dates' => [
            '2026-03-07',
            '2026-03-14',
            '2026-03-21',
            '2026-04-04',
            '2026-05-02',
            '2026-06-06',
        ],
        'status' => 'active',
    ]);
}

function enrollPending(Student $student, CourseClass $class): void
{
    DB::table('enrollments')->insert([
        'course_class_id' => $class->id,
        'course_id' => $class->course_id,
        'student_id' => $student->id,
        'status' => 'active',
        'payment_status' => 'pending_payment',
        'enrolled_at' => '2026-03-01',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

/**
 * 老仓 markAttendance 移植：插考勤记录 + 模拟考勤扣次
 * （present 扣 1；leave/makeup 原班展示不扣——AttendanceCreditSync 真实接线在切片 6）。
 */
function markMonthlyAttendance(Student $student, CourseClass $class, string $date, string $status): AttendanceRecord
{
    $record = AttendanceRecord::query()->create([
        'student_id' => $student->id,
        'course_class_id' => $class->id,
        'class_date' => $date,
        'status' => $status,
    ]);

    if ($status === AttendanceStatus::Present->value) {
        app(CreditLedgerService::class)->applyDelta(
            $student,
            LedgerType::Consume,
            -1,
            (int) $class->course_id,
            [
                'courseClassId' => $class->id,
                'attendanceId' => $record->id,
                'remark' => "点名扣次 {$date}",
                'allowNegative' => true,
            ],
        );
    }

    return $record;
}

/**
 * @return array{student: Student, course: Course, class: CourseClass}
 */
function monthlyPlanSetup(array $dates): array
{
    $student = Student::create([
        'name' => '月缴学员',
        'parent_name' => '家长',
        'parent_phone' => '13100004444',
    ]);

    $course = Course::create([
        'name' => '月缴课程',
        'lesson_price' => 100,
        'total_lessons' => count($dates),
        'is_enrollable' => true,
    ]);

    $class = CourseClass::create([
        'course_id' => $course->id,
        'name' => '月缴结算班',
        'start_time' => '09:00',
        'end_time' => '10:30',
        'max_students' => 30,
        'class_dates' => $dates,
        'status' => 'active',
    ]);

    DB::table('enrollments')->insert([
        'course_class_id' => $class->id,
        'course_id' => $course->id,
        'student_id' => $student->id,
        'status' => 'active',
        'payment_status' => 'pending_payment',
        'enrolled_at' => $dates[0],
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    return compact('student', 'course', 'class');
}

test('ops can open four-month plan without crediting lessons', function () {
    ['student' => $student, 'course' => $course] = monthlyPlanSetup([
        '2026-03-07', '2026-03-14', '2026-03-21',
        '2026-04-04', '2026-05-02', '2026-06-06',
    ]);
    $class = CourseClass::query()->where('course_id', $course->id)->sole();

    actingAs($this->admin)
        ->post('/admin/billing/payments', [
            'billing_mode' => 'monthly',
            'student_id' => $student->id,
            'course_class_id' => $class->id,
        ])->assertRedirect('/admin/billing/payments/create?'.http_build_query([
            'student_id' => $student->id,
            'course_class_id' => $class->id,
            'billing_mode' => 'monthly_collect',
        ]));

    $rows = PaymentInstallment::query()
        ->where('student_id', $student->id)
        ->where('course_class_id', $class->id)
        ->orderBy('installment_no')
        ->get();

    expect($rows)->toHaveCount(4)
        ->and($rows->pluck('due_date')->map(fn ($d) => $d->toDateString())->all())->toBe([
            '2026-03-31',
            '2026-04-30',
            '2026-05-31',
            '2026-06-30',
        ])
        ->and(round((float) $rows->sum('amount'), 2))->toBe(0.0)
        ->and(app(CreditLedgerService::class)->balanceFor($student->id, $course->id))->toBe(0);

    expect(
        Payment::query()
            ->where('student_id', $student->id)
            ->where('course_class_id', $class->id)
            ->count()
    )->toBe(0);

    expect(DB::table('enrollments')->where([
        'student_id' => $student->id,
        'course_class_id' => $class->id,
    ])->value('payment_status'))->toBe('paid');
});

test('月缴生点名负余额不把报名改成 overdue（逾期只看月缴行）', function () {
    $this->travelTo('2026-04-15');

    ['student' => $student, 'course' => $course, 'class' => $class] = monthlyPlanSetup([
        '2026-03-07', '2026-03-14', '2026-03-21',
        '2026-04-04', '2026-05-02', '2026-06-06',
    ]);

    app(InstallmentService::class)->openPlan($student, $class, 100, $this->admin);

    markMonthlyAttendance($student, $class, '2026-03-07', AttendanceStatus::Present->value);
    markMonthlyAttendance($student, $class, '2026-03-14', AttendanceStatus::Present->value);

    // 月缴生先上课后结算：负余额只表示已上课待结算，逾期只看月缴行，报名不动
    $enrollment = Enrollment::query()
        ->where('student_id', $student->id)
        ->where('course_class_id', $class->id)
        ->firstOrFail();

    expect(app(CreditLedgerService::class)->balanceFor($student->id, $course->id))->toBe(-2)
        ->and($enrollment->fresh()->payment_status)->toBe(EnrollmentPaymentStatus::Paid);
});

test('collect settles present lessons times unit price and credits after pay', function () {
    $this->travelTo('2026-04-15');

    ['student' => $student, 'course' => $course, 'class' => $class] = monthlyPlanSetup([
        '2026-03-07', '2026-03-14', '2026-03-21',
        '2026-04-04', '2026-05-02', '2026-06-06',
    ]);

    app(InstallmentService::class)->openPlan($student, $class, 100, $this->admin);

    markMonthlyAttendance($student, $class, '2026-03-07', AttendanceStatus::Present->value);
    markMonthlyAttendance($student, $class, '2026-03-14', AttendanceStatus::Present->value);
    markMonthlyAttendance($student, $class, '2026-03-21', AttendanceStatus::Leave->value);

    expect(app(CreditLedgerService::class)->balanceFor($student->id, $course->id))->toBe(-2);

    $installment = PaymentInstallment::query()
        ->where('student_id', $student->id)
        ->where('installment_no', 1)
        ->firstOrFail();

    actingAs($this->admin)
        ->post('/admin/billing/payments', [
            'billing_mode' => 'monthly_collect',
            'student_id' => $student->id,
            'course_class_id' => $class->id,
            'installment_id' => $installment->id,
            'payment_method' => 'wechat',
            'payment_date' => today()->toDateString(),
            'amount' => 200,
            'lessons' => 2,
            'remark' => '家长微信转账',
        ])->assertRedirect();

    $installment->refresh();

    expect($installment->status)->toBe(InstallmentStatus::Paid)
        ->and((int) $installment->lessons_credited)->toBe(2)
        ->and((float) $installment->amount)->toBe(200.0)
        ->and($installment->payment_id)->not->toBeNull()
        ->and(app(CreditLedgerService::class)->balanceFor($student->id, $course->id))->toBe(0);

    $receipt = Payment::query()->findOrFail($installment->payment_id);

    expect((int) $receipt->lessons_purchased)->toBe(2)
        ->and((float) $receipt->final_amount)->toBe(200.0)
        ->and($receipt->billing_mode)->toBe(BillingMode::Monthly)
        ->and($receipt->remark)->toBe('家长微信转账');
});

test('settleMonth bills completed makeup original days as well as present', function () {
    ['student' => $student, 'course' => $course, 'class' => $class] = monthlyPlanSetup([
        '2026-03-07', '2026-03-14', '2026-03-21',
        '2026-04-04', '2026-05-02', '2026-06-06',
    ]);

    app(InstallmentService::class)->openPlan($student, $class, 100, $this->admin);

    markMonthlyAttendance($student, $class, '2026-03-07', AttendanceStatus::Present->value);
    markMonthlyAttendance($student, $class, '2026-03-14', AttendanceStatus::Leave->value);
    markMonthlyAttendance($student, $class, '2026-03-21', AttendanceStatus::Makeup->value);

    // 已完成补课：3-21 计费；未完成补课：3-14 不计费
    DB::table('makeup_classes')->insert([
        'student_id' => $student->id,
        'original_class_id' => $class->id,
        'original_date' => '2026-03-21',
        'makeup_class_id' => $class->id,
        'makeup_date' => '2026-03-28',
        'status' => 'completed',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    DB::table('makeup_classes')->insert([
        'student_id' => $student->id,
        'original_class_id' => $class->id,
        'original_date' => '2026-03-14',
        'makeup_class_id' => $class->id,
        'makeup_date' => '2026-03-28',
        'status' => 'pending',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $installment = PaymentInstallment::query()
        ->where('student_id', $student->id)
        ->where('installment_no', 1)
        ->firstOrFail();

    $settled = app(InstallmentService::class)->settleMonth($installment);

    expect((int) $settled->lessons_credited)->toBe(2)
        ->and((float) $settled->amount)->toBe(200.0);
});

test('collect can credit while course balance stays negative after prior debt', function () {
    $this->travelTo('2026-04-15');

    ['student' => $student, 'course' => $course, 'class' => $class] = monthlyPlanSetup([
        '2026-03-07', '2026-03-14', '2026-03-21',
        '2026-04-04', '2026-05-02', '2026-06-06',
    ]);

    app(InstallmentService::class)->openPlan($student, $class, 100, $this->admin);

    markMonthlyAttendance($student, $class, '2026-03-07', AttendanceStatus::Present->value);
    markMonthlyAttendance($student, $class, '2026-03-14', AttendanceStatus::Present->value);

    // 模拟跨月已上课未结清：余额比本月应入账更深
    DB::table('student_course_credits')
        ->where('student_id', $student->id)
        ->where('course_id', $course->id)
        ->update(['lesson_credit' => -10]);

    $installment = PaymentInstallment::query()
        ->where('student_id', $student->id)
        ->where('installment_no', 1)
        ->firstOrFail();

    app(InstallmentService::class)->collect($installment, ['payment_method' => 'cash'], $this->admin);

    expect(app(CreditLedgerService::class)->balanceFor($student->id, $course->id))->toBe(-8)
        ->and($installment->fresh()->status)->toBe(InstallmentStatus::Paid);
});

test('sync overdue command marks past-due pending installments', function () {
    $this->travelTo('2026-04-15');

    ['student' => $student, 'class' => $class] = monthlyPlanSetup([
        '2026-03-07', '2026-03-14', '2026-03-21',
        '2026-04-04', '2026-05-02', '2026-06-06',
    ]);

    app(InstallmentService::class)->openPlan($student, $class, 100, $this->admin);

    markMonthlyAttendance($student, $class, '2026-03-07', AttendanceStatus::Present->value);

    $march = PaymentInstallment::query()
        ->where('student_id', $student->id)
        ->where('installment_no', 1)
        ->firstOrFail();

    expect((float) $march->amount)->toBe(0.0);

    $this->artisan('payments:sync-installment-overdue')->assertSuccessful();

    $march->refresh();

    expect($march->status)->toBe(InstallmentStatus::Overdue)
        ->and((int) $march->lessons_credited)->toBe(1)
        ->and((float) $march->amount)->toBe(100.0);
});

test('full cash payment is blocked while monthly plan is open', function () {
    ['student' => $student, 'course' => $course, 'class' => $class] = monthlyPlanSetup([
        '2026-03-07', '2026-03-14', '2026-03-21',
        '2026-04-04', '2026-05-02', '2026-06-06',
    ]);

    app(InstallmentService::class)->openPlan($student, $class, 100, $this->admin);

    actingAs($this->admin)
        ->post('/admin/billing/payments', [
            'billing_mode' => 'full',
            'student_id' => $student->id,
            'course_class_id' => $class->id,
            'package_lessons' => 6,
            'unit_price' => 100,
            'payment_method' => 'cash',
            'payment_date' => today()->toDateString(),
        ])
        ->assertSessionHasErrors('student_id');

    expect(Payment::query()->where('student_id', $student->id)->count())->toBe(0);
});

test('payments create can open monthly plan then collect', function () {
    // 4 月中：仅 3 月已过完可收；4–6 月不出现在收款列表
    $this->travelTo('2026-04-15');

    ['student' => $student, 'course' => $course, 'class' => $class] = monthlyPlanSetup([
        '2026-03-07', '2026-03-14', '2026-03-21',
        '2026-04-04', '2026-05-02', '2026-06-06',
    ]);

    actingAs($this->admin)
        ->post('/admin/billing/payments', [
            'billing_mode' => 'monthly',
            'student_id' => $student->id,
            'course_class_id' => $class->id,
            'unit_price' => 100,
        ])->assertRedirect('/admin/billing/payments/create?'.http_build_query([
            'student_id' => $student->id,
            'course_class_id' => $class->id,
            'billing_mode' => 'monthly_collect',
        ]));

    expect(
        PaymentInstallment::query()
            ->where('student_id', $student->id)
            ->where('course_class_id', $class->id)
            ->count()
    )->toBe(4)
        ->and(app(CreditLedgerService::class)->balanceFor($student->id, $course->id))->toBe(0);

    markMonthlyAttendance($student, $class, '2026-03-07', AttendanceStatus::Present->value);
    markMonthlyAttendance($student, $class, '2026-03-14', AttendanceStatus::Present->value);

    $installment = PaymentInstallment::query()
        ->where('student_id', $student->id)
        ->where('installment_no', 1)
        ->firstOrFail();

    actingAs($this->admin)
        ->get('/admin/billing/payments/create?'.http_build_query([
            'student_id' => $student->id,
            'course_class_id' => $class->id,
            'billing_mode' => 'monthly_collect',
        ]))
        ->assertOk()
        ->assertInertia(function (AssertableInertia $page) {
            $page->component('billing/Payments/Create')
                ->where('hasOpenMonthly', true)
                ->where('preferredBillingMode', 'monthly_collect')
                ->where('defaultUnitPrice', 100)
                ->has('openMonthlyInstallments', 1)
                ->where('openMonthlyInstallments.0.installment_no', 1)
                ->where('openMonthlyInstallments.0.billable_lessons', 2)
                ->where('openMonthlyInstallments.0.amount', 200)
                ->where('openMonthlyInstallments.0.unit_price', 100)
                ->has('openMonthlyInstallments.0.status_label')
                ->has('openMonthlyInstallments.0.due_date');
        });

    actingAs($this->admin)
        ->post('/admin/billing/payments', [
            'billing_mode' => 'monthly_collect',
            'student_id' => $student->id,
            'course_class_id' => $class->id,
            'installment_id' => $installment->id,
            'payment_method' => 'wechat',
            'payment_date' => today()->toDateString(),
            'amount' => 200,
            'lessons' => 2,
            'remark' => '新增缴费月缴收款',
        ])->assertRedirect("/admin/classes/{$class->id}");

    expect($installment->fresh()->status)->toBe(InstallmentStatus::Paid)
        ->and(app(CreditLedgerService::class)->balanceFor($student->id, $course->id))->toBe(0)
        ->and(
            Payment::query()
                ->where('student_id', $student->id)
                ->where('status', 'paid')
                ->count()
        )->toBe(1);
});

test('monthly collect rejects current unfinished month', function () {
    $this->travelTo('2026-03-15');

    ['student' => $student, 'course' => $course, 'class' => $class] = monthlyPlanSetup([
        '2026-03-07', '2026-03-14', '2026-03-21',
        '2026-04-04', '2026-05-02', '2026-06-06',
    ]);

    app(InstallmentService::class)->openPlan($student, $class, 100, $this->admin);
    markMonthlyAttendance($student, $class, '2026-03-07', AttendanceStatus::Present->value);

    $march = PaymentInstallment::query()
        ->where('student_id', $student->id)
        ->where('installment_no', 1)
        ->firstOrFail();

    actingAs($this->admin)
        ->from('/admin/billing/payments/create')
        ->post('/admin/billing/payments', [
            'billing_mode' => 'monthly_collect',
            'student_id' => $student->id,
            'course_class_id' => $class->id,
            'installment_id' => $march->id,
            'payment_method' => 'wechat',
            'payment_date' => today()->toDateString(),
            'amount' => 100,
            'lessons' => 1,
        ])
        ->assertRedirect()
        ->assertSessionHasErrors('installment');

    expect($march->fresh()->status)->toBe(InstallmentStatus::Pending);
});

test('monthly settlement blocks a stale zero row when a closed month has attended lessons', function () {
    // 老仓 MonthlySettlementTest 移植（service 级；settleAndFinish HTTP 入口随切片 5）
    $this->travelTo('2026-04-15 10:00:00');

    ['student' => $student, 'course' => $course, 'class' => $class] = monthlyPlanSetup([
        '2026-03-07',
        '2026-04-07',
        '2026-05-07',
    ]);
    app(InstallmentService::class)->openPlan($student, $class, 100, $this->admin);

    markMonthlyAttendance($student, $class, '2026-03-07', AttendanceStatus::Present->value);

    $march = PaymentInstallment::query()->whereDate('due_date', '2026-03-31')->firstOrFail();

    expect((float) $march->amount)->toBe(0.0);

    $quote = app(InstallmentService::class)->monthlySettlementQuote($student, $class);

    expect($quote['is_monthly'])->toBeTrue()
        ->and($quote['blockers'])->toHaveCount(1)
        ->and($quote['blockers'][0]['type'])->toBe('monthly_unpaid')
        ->and($quote['blockers'][0]['month'])->toBe('2026-03')
        ->and($quote['blockers'][0]['lessons'])->toBe(1)
        ->and((float) $quote['blockers'][0]['amount'])->toBe(100.0);

    expect(Payment::query()->count())->toBe(0)
        ->and($march->fresh()->status)->toBe(InstallmentStatus::Pending)
        ->and((float) $march->fresh()->amount)->toBe(0.0);
});

test('monthly settlement collects the current month once and cancels future months', function () {
    $this->travelTo('2026-04-15 10:00:00');

    ['student' => $student, 'course' => $course, 'class' => $class] = monthlyPlanSetup([
        '2026-04-07',
        '2026-05-07',
    ]);
    app(InstallmentService::class)->openPlan($student, $class, 100, $this->admin);

    markMonthlyAttendance($student, $class, '2026-04-07', AttendanceStatus::Present->value);

    $result = app(InstallmentService::class)->finalizeForSettlement($student, $class, $this->admin);

    $payment = Payment::query()->sole();
    $april = PaymentInstallment::query()->whereDate('due_date', '2026-04-30')->firstOrFail();
    $may = PaymentInstallment::query()->whereDate('due_date', '2026-05-31')->firstOrFail();

    expect($result['is_monthly'])->toBeTrue()
        ->and($result['collected_lessons'])->toBe(1)
        ->and((float) $result['collected_amount'])->toBe(100.0)
        ->and($result['canceled_installments'])->toBe(1)
        ->and((float) $payment->final_amount)->toBe(100.0)
        ->and($payment->billing_mode)->toBe(BillingMode::Monthly)
        ->and($payment->lessons_purchased)->toBe(1)
        ->and($payment->created_by)->toBe($this->admin->id)
        ->and($april->status)->toBe(InstallmentStatus::Paid)
        ->and($april->payment_id)->toBe($payment->id)
        ->and($may->status)->toBe(InstallmentStatus::Cancelled)
        ->and(app(CreditLedgerService::class)->balanceFor($student->id, $course->id))->toBe(0);
});

test('monthly settlement cancels genuinely empty closed current and future months without payment', function () {
    $this->travelTo('2026-04-15 10:00:00');

    ['student' => $student, 'class' => $class] = monthlyPlanSetup([
        '2026-03-07',
        '2026-04-07',
        '2026-05-07',
    ]);
    app(InstallmentService::class)->openPlan($student, $class, 100, $this->admin);

    $result = app(InstallmentService::class)->finalizeForSettlement($student, $class, $this->admin);

    expect($result['is_monthly'])->toBeTrue()
        ->and($result['collected_lessons'])->toBe(0)
        ->and($result['canceled_installments'])->toBe(3);

    expect(Payment::query()->count())->toBe(0)
        ->and(PaymentInstallment::query()->pluck('status')->unique()->values()->all())->toBe([InstallmentStatus::Cancelled]);
});

test('monthly settlement does not charge a closed month again after it was collected', function () {
    $this->travelTo('2026-04-15 10:00:00');

    ['student' => $student, 'class' => $class] = monthlyPlanSetup([
        '2026-03-07',
        '2026-04-07',
        '2026-05-07',
    ]);
    app(InstallmentService::class)->openPlan($student, $class, 100, $this->admin);

    markMonthlyAttendance($student, $class, '2026-03-07', AttendanceStatus::Present->value);

    $march = PaymentInstallment::query()->whereDate('due_date', '2026-03-31')->firstOrFail();

    app(InstallmentService::class)->collect($march, [
        'payment_method' => 'cash',
        'payment_date' => today()->toDateString(),
    ], $this->admin);

    $result = app(InstallmentService::class)->finalizeForSettlement($student, $class, $this->admin);

    expect($result['blockers'] ?? [])->toBe([]);

    expect(Payment::query()->count())->toBe(1)
        ->and((float) Payment::query()->sole()->final_amount)->toBe(100.0)
        ->and($march->fresh()->status)->toBe(InstallmentStatus::Paid);
});
