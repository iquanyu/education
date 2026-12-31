<?php

use App\Domain\Access\Data\UserRole;
use App\Domain\Attendance\Data\AttendanceStatus;
use App\Domain\Attendance\Models\AttendanceRecord;
use App\Domain\Billing\Data\BillingMode;
use App\Domain\Billing\Data\InstallmentStatus;
use App\Domain\Billing\Data\LedgerType;
use App\Domain\Billing\Data\PaymentStatus;
use App\Domain\Billing\Models\Payment;
use App\Domain\Billing\Models\PaymentInstallment;
use App\Domain\Billing\Models\PaymentRefund;
use App\Domain\Billing\Models\StudentCreditLedger;
use App\Domain\Billing\Services\CreditLedgerService;
use App\Domain\Billing\Services\Installments\InstallmentService;
use App\Domain\Billing\Services\PaymentService;
use App\Domain\Catalog\Models\Course;
use App\Domain\Enrollment\Data\EnrollmentStatus;
use App\Domain\Enrollment\Models\Enrollment;
use App\Domain\Scheduling\Models\CourseClass;
use App\Domain\Student\Models\Student;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->admin = User::factory()->role(UserRole::Admin)->create();
});

/**
 * 老仓 PaymentRefundTest 基座：10 节 × ¥100 现金全款。
 *
 * @return array{student: Student, course: Course, class: CourseClass}
 */
function refundSetup(): array
{
    $student = Student::create([
        'name' => '退费测试学员',
        'parent_name' => '家长',
        'parent_phone' => '13100005555',
    ]);

    $course = Course::create([
        'name' => '退费测试课程',
        'lesson_price' => 100,
        'total_lessons' => 10,
        'is_enrollable' => true,
    ]);

    $classDates = [];
    $cursor = Carbon::parse('2026-09-01');
    while (count($classDates) < 10) {
        $classDates[] = $cursor->toDateString();
        $cursor->addDay();
    }

    $class = CourseClass::create([
        'course_id' => $course->id,
        'name' => '退费测试班',
        'start_time' => '09:00',
        'end_time' => '10:30',
        'max_students' => 30,
        'class_dates' => $classDates,
        'status' => 'active',
    ]);

    DB::table('enrollments')->insert([
        'course_class_id' => $class->id,
        'course_id' => $course->id,
        'student_id' => $student->id,
        'status' => 'active',
        'payment_status' => 'pending_payment',
        'enrolled_at' => '2026-09-01',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    return compact('student', 'course', 'class');
}

function payRefundSetup(string $method = 'cash', string $date = '2026-09-01', array $overrides = []): Payment
{
    ['student' => $student, 'class' => $class] = refundSetup();

    actingAs(test()->admin)->post('/admin/billing/payments', array_merge([
        'student_id' => $student->id,
        'course_class_id' => $class->id,
        'billing_mode' => 'full',
        'package_lessons' => 10,
        'unit_price' => 100,
        'payment_method' => $method,
        'payment_date' => $date,
    ], $overrides))->assertRedirect();

    return Payment::query()->where('student_id', $student->id)->sole();
}

test('admin can refund a paid payment and enrollment returns to pending payment', function () {
    $payment = payRefundSetup();

    actingAs($this->admin)
        ->post("/admin/billing/payments/{$payment->id}/refund", [
            'remark' => '家长申请退费',
            'remove_from_class' => false,
        ])->assertRedirect();

    $payment->refresh();

    expect($payment->status)->toBe(PaymentStatus::Refunded)
        ->and((float) $payment->refunded_amount)->toBe(1000.0)
        ->and($payment->remark)->toContain('家长申请退费')
        ->and($payment->remark)->toContain('未上 10 节');

    $refund = PaymentRefund::query()->where('payment_id', $payment->id)->sole();
    expect($refund->voucher_no)->toBe(PaymentRefund::makeVoucherNo((int) $refund->id))
        ->and($refund->refundable_lessons)->toBe(10)
        ->and((float) $refund->amount)->toBe(1000.0);

    // 报名退回待缴
    expect(DB::table('enrollments')->where('student_id', $payment->student_id)
        ->value('payment_status'))->toBe('pending_payment');

    // lot 扣回 + 复式不变量
    expect(app(CreditLedgerService::class)->balanceFor($payment->student_id, $payment->course_id))->toBe(0)
        ->and(StudentCreditLedger::query()->where('payment_id', $payment->id)
            ->where('type', LedgerType::Refund->value)
            ->where('lessons_delta', -10)->exists())->toBeTrue();
});

test('admin can refund and drop student from class', function () {
    $payment = payRefundSetup('wechat');

    actingAs($this->admin)
        ->post("/admin/billing/payments/{$payment->id}/refund", [
            'remove_from_class' => true,
            'remark' => '不再上课',
        ])->assertRedirect();

    $payment->refresh();

    expect($payment->status)->toBe(PaymentStatus::Refunded)
        ->and(Enrollment::query()->where('student_id', $payment->student_id)
            ->where('course_class_id', $payment->course_class_id)
            ->value('status'))->toBe(EnrollmentStatus::Dropped);
});

test('结课课程退费被拒：走结课余额台账（enum 解包回归防护）', function () {
    $payment = payRefundSetup();

    // 课程结课（直接置状态，聚焦退费防线本身）
    Course::query()->whereKey($payment->course_id)->update(['status' => 'finished']);

    actingAs($this->admin)
        ->from('/admin/billing/payments')
        ->post("/admin/billing/payments/{$payment->id}/refund", [
            'remove_from_class' => false,
        ])->assertRedirect()
        ->assertSessionHasErrors('payment');

    // value() 取回是枚举实例（Laravel 13 cast），曾经 === 字符串恒 false 防线失效
    expect($payment->fresh()->status)->toBe(PaymentStatus::Paid)
        ->and(PaymentRefund::query()->where('payment_id', $payment->id)->count())->toBe(0);
});

test('cannot refund a payment that is already refunded', function () {
    $payment = payRefundSetup();

    actingAs($this->admin)
        ->post("/admin/billing/payments/{$payment->id}/refund", [
            'remove_from_class' => false,
        ])->assertRedirect();

    actingAs($this->admin)
        ->from("/admin/billing/payments/{$payment->id}")
        ->post("/admin/billing/payments/{$payment->id}/refund", [
            'remove_from_class' => true,
        ])->assertRedirect()
        ->assertSessionHasErrors('payment');

    expect(PaymentRefund::query()->where('payment_id', $payment->id)->count())->toBe(1);
});

test('admin can record a new payment after refund', function () {
    $payment = payRefundSetup('alipay', '2026-09-01');

    actingAs($this->admin)
        ->post("/admin/billing/payments/{$payment->id}/refund", [
            'remove_from_class' => false,
        ])->assertRedirect();

    // 重缴（换日期绕开幂等 cache）
    actingAs($this->admin)
        ->post('/admin/billing/payments', [
            'student_id' => $payment->student_id,
            'course_class_id' => $payment->course_class_id,
            'billing_mode' => 'full',
            'package_lessons' => 10,
            'unit_price' => 100,
            'payment_method' => 'cash',
            'payment_date' => '2026-09-05',
        ])->assertRedirect();

    expect(Payment::query()->where('student_id', $payment->student_id)->count())->toBe(2);

    $repay = Payment::query()
        ->where('student_id', $payment->student_id)
        ->where('status', PaymentStatus::Paid)
        ->sole();

    expect($repay->payment_date->toDateString())->toBe('2026-09-05')
        ->and(DB::table('enrollments')->where('student_id', $payment->student_id)
            ->value('payment_status'))->toBe('paid');
});

/**
 * 老仓 PrepaidLeaveSettlementTest 基座：10 节 × ¥40 全款，7 present + 3 leave，余额 3。
 *
 * @return array{student: Student, class: CourseClass, payment: Payment}
 */
function prepaidLeaveSetup(): array
{
    ['student' => $student, 'course' => $course, 'class' => $class] = refundSetup();

    // 覆盖为 40 元课程基座
    DB::table('payments')->insert([
        'student_id' => $student->id,
        'course_class_id' => $class->id,
        'course_id' => $course->id,
        'package_lessons' => 10,
        'lessons_purchased' => 10,
        'lessons_credited' => 0,
        'unit_price' => 40,
        'original_amount' => 400,
        'discount_type' => 'none',
        'discount_amount' => 0,
        'final_amount' => 400,
        'payment_method' => 'cash',
        'payment_date' => '2026-09-01',
        'status' => 'paid',
        'billing_mode' => 'full',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $payment = Payment::query()->where('student_id', $student->id)->sole();

    DB::table('enrollments')
        ->where('student_id', $student->id)
        ->update(['payment_status' => 'paid']);

    DB::table('student_course_credits')->insert([
        'student_id' => $student->id,
        'course_id' => $course->id,
        'lesson_credit' => 10,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    DB::table('student_credit_ledgers')->insert([
        'student_id' => $student->id,
        'type' => 'purchase',
        'lessons_delta' => 10,
        'course_id' => $course->id,
        'course_class_id' => $class->id,
        'payment_id' => $payment->id,
        'remark' => '缴费购买 10 课次',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    // 7 present（扣 7 次余额）+ 3 leave
    $dates = $class->class_dates;
    $credits = app(CreditLedgerService::class);

    foreach (array_slice($dates, 0, 7) as $date) {
        $record = AttendanceRecord::query()->create([
            'student_id' => $student->id,
            'course_class_id' => $class->id,
            'class_date' => $date,
            'status' => AttendanceStatus::Present,
        ]);
        $credits->applyDelta($student, LedgerType::Consume, -1, $course->id, [
            'courseClassId' => $class->id,
            'attendanceId' => $record->id,
            'allowNegative' => true,
        ]);
    }

    foreach (array_slice($dates, 7, 3) as $date) {
        AttendanceRecord::query()->create([
            'student_id' => $student->id,
            'course_class_id' => $class->id,
            'class_date' => $date,
            'status' => AttendanceStatus::Leave,
        ]);
    }

    return ['student' => $student, 'class' => $class, 'payment' => $payment];
}

test('prepaid leave settlement summarizes leftover after payment', function () {
    ['student' => $student, 'class' => $class] = prepaidLeaveSetup();

    $summary = app(CreditLedgerService::class)->prepaidLeaveSettlement($student, $class);

    expect($summary['leave_after_payment'])->toBe(3)
        ->and($summary['positive_balance'])->toBe(3)
        ->and($summary['carry_lessons'])->toBe(3)
        ->and($summary['refundable_lessons'])->toBe(3)
        ->and($summary['refund_amount'])->toBe(120.0)
        ->and($summary['effective_unit_price'])->toBe(40.0);
});

test('settle with carry keeps balance and writes carry ledger', function () {
    ['student' => $student, 'class' => $class, 'payment' => $payment] = prepaidLeaveSetup();

    actingAs($this->admin)
        ->post("/admin/billing/students/{$student->id}/settle/{$class->id}", [
            'prepaid_disposition' => 'carry',
        ])->assertRedirect();

    expect(Enrollment::query()->where('student_id', $student->id)
        ->where('course_class_id', $class->id)->value('status'))->toBe(EnrollmentStatus::Finished)
        ->and(app(CreditLedgerService::class)->balanceFor($student->id, (int) $class->course_id))->toBe(3)
        ->and($payment->fresh()->status)->toBe(PaymentStatus::Paid)
        ->and(StudentCreditLedger::query()->where([
            'student_id' => $student->id,
            'course_class_id' => $class->id,
            'type' => LedgerType::Carry->value,
            'lessons_delta' => 0,
        ])->exists())->toBeTrue();
});

test('settle with refund returns unused prepaid lessons at effective unit price', function () {
    ['student' => $student, 'class' => $class, 'payment' => $payment] = prepaidLeaveSetup();

    actingAs($this->admin)
        ->post("/admin/billing/students/{$student->id}/settle/{$class->id}", [
            'prepaid_disposition' => 'refund',
        ])->assertRedirect();

    expect(app(CreditLedgerService::class)->balanceFor($student->id, (int) $class->course_id))->toBe(0)
        ->and($payment->fresh()->status)->toBe(PaymentStatus::Refunded)
        ->and((float) $payment->fresh()->refunded_amount)->toBe(120.0);
});

/**
 * 老仓历史回算基座：缴费单登记 35 节，opening 只入账 33 节，消耗 25 节，余额 8 节。
 *
 * @return array{student: Student, class: CourseClass, payment: Payment}
 */
function backfilledBalanceSetup(): array
{
    ['student' => $student, 'course' => $course, 'class' => $class] = refundSetup();

    $payment = Payment::query()->create([
        'student_id' => $student->id,
        'course_class_id' => $class->id,
        'course_id' => $course->id,
        'package_lessons' => 35,
        'lessons_purchased' => 35,
        'lessons_credited' => 0,
        'unit_price' => 40,
        'original_amount' => 1400,
        'discount_type' => 'none',
        'discount_amount' => 0,
        'final_amount' => 1400,
        'payment_method' => 'wechat',
        'payment_date' => '2026-09-01',
        'status' => PaymentStatus::Paid,
        'billing_mode' => BillingMode::Full,
    ]);

    DB::table('student_course_credits')->insert([
        'student_id' => $student->id,
        'course_id' => $course->id,
        'lesson_credit' => 8,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    DB::table('student_credit_ledgers')->insert([
        'student_id' => $student->id,
        'type' => 'opening',
        'lessons_delta' => 33,
        'course_id' => $course->id,
        'course_class_id' => $class->id,
        'payment_id' => $payment->id,
        'remark' => '系统回算：估购35−估耗2',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $consumeRows = [];
    foreach (range(1, 25) as $i) {
        $consumeRows[] = [
            'student_id' => $student->id,
            'type' => 'consume',
            'lessons_delta' => -1,
            'course_id' => $course->id,
            'course_class_id' => $class->id,
            'remark' => '考勤扣次',
            'created_at' => now(),
            'updated_at' => now(),
        ];
    }
    DB::table('student_credit_ledgers')->insert($consumeRows);

    return ['student' => $student, 'class' => $class, 'payment' => $payment];
}

test('退费报价按实际入账课次计算，不按缴费单登记数多退', function () {
    ['student' => $student, 'class' => $class, 'payment' => $payment] = backfilledBalanceSetup();

    $credits = app(CreditLedgerService::class);
    $quote = $credits->refundQuote($payment);

    expect($quote['purchased'])->toBe(35)
        ->and($quote['credited'])->toBe(33)
        ->and($quote['consumed'])->toBe(25)
        ->and($quote['refundable_lessons'])->toBe(8)
        ->and($quote['refund_amount'])->toBe(320.0);

    $summary = $credits->prepaidLeaveSettlement($student, $class);

    expect($summary['carry_lessons'])->toBe(8)
        ->and($summary['refundable_lessons'])->toBe(8)
        ->and($summary['refund_amount'])->toBe(320.0);
});

test('单人结课选退费时只退实际余额，不多退未入账课次', function () {
    ['student' => $student, 'class' => $class] = backfilledBalanceSetup();

    app(PaymentService::class)->settleAndFinish($student, $class, $this->admin, 'refund');

    $refund = PaymentRefund::query()->where('student_id', $student->id)->sole();

    expect($refund->refundable_lessons)->toBe(8)
        ->and((float) $refund->amount)->toBe(320.0)
        ->and(app(CreditLedgerService::class)->balanceFor($student->id, (int) $class->course_id))->toBe(0);
});

/**
 * 老仓混合来源基座：现金缴费剩余 7 节 + 结转补录（carry，非现金）6 节，余额 13 节。
 *
 * @return array{student: Student, class: CourseClass}
 */
function mixedSourceBalanceSetup(): array
{
    ['student' => $student, 'course' => $course, 'class' => $class] = refundSetup();

    $cashPayment = Payment::query()->create([
        'student_id' => $student->id,
        'course_class_id' => $class->id,
        'course_id' => $course->id,
        'package_lessons' => 35,
        'lessons_purchased' => 35,
        'lessons_credited' => 0,
        'unit_price' => 40,
        'original_amount' => 1400,
        'discount_type' => 'none',
        'discount_amount' => 0,
        'final_amount' => 1400,
        'payment_method' => 'cash',
        'payment_date' => '2026-09-01',
        'status' => PaymentStatus::Paid,
        'billing_mode' => BillingMode::Full,
    ]);

    $carryPayment = Payment::query()->create([
        'student_id' => $student->id,
        'course_class_id' => $class->id,
        'course_id' => $course->id,
        'package_lessons' => 6,
        'lessons_purchased' => 6,
        'lessons_credited' => 0,
        'unit_price' => 40,
        'original_amount' => 240,
        'discount_type' => 'none',
        'discount_amount' => 0,
        'final_amount' => 240,
        'payment_method' => 'carry',
        'payment_date' => '2026-09-02',
        'status' => PaymentStatus::Paid,
        'billing_mode' => BillingMode::Lessons,
        'remark' => '补录结转：上一期课程剩余',
    ]);

    DB::table('student_course_credits')->insert([
        'student_id' => $student->id,
        'course_id' => $course->id,
        'lesson_credit' => 13,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    DB::table('student_credit_ledgers')->insert([
        'student_id' => $student->id,
        'type' => 'opening',
        'lessons_delta' => 31,
        'course_id' => $course->id,
        'course_class_id' => $class->id,
        'payment_id' => $cashPayment->id,
        'remark' => '系统回算：估购35−估耗4',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $consumeRows = [];
    foreach (range(1, 24) as $i) {
        $consumeRows[] = [
            'student_id' => $student->id,
            'type' => 'consume',
            'lessons_delta' => -1,
            'course_id' => $course->id,
            'course_class_id' => $class->id,
            'remark' => '考勤扣次',
            'created_at' => now(),
            'updated_at' => now(),
        ];
    }
    DB::table('student_credit_ledgers')->insert($consumeRows);

    DB::table('student_credit_ledgers')->insert([
        'student_id' => $student->id,
        'type' => 'purchase',
        'lessons_delta' => 6,
        'course_id' => $course->id,
        'course_class_id' => $class->id,
        'payment_id' => $carryPayment->id,
        'remark' => '缴费购买 6 课次',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    return ['student' => $student, 'class' => $class];
}

test('结课退费计划按来源拆分现金与非现金余额', function () {
    ['student' => $student, 'class' => $class] = mixedSourceBalanceSetup();

    $summary = app(CreditLedgerService::class)->prepaidLeaveSettlement($student, $class);

    expect($summary['positive_balance'])->toBe(13)
        ->and($summary['carry_lessons'])->toBe(13)
        ->and($summary['cash_lessons'])->toBe(7)
        ->and($summary['noncash_lessons'])->toBe(6)
        ->and($summary['refundable_lessons'])->toBe(7)
        ->and($summary['refund_amount'])->toBe(280.0)
        ->and($summary['refunds'])->toHaveCount(1);
});

test('单人结课退费退清全部余额：现金出凭证，非现金冲正', function () {
    ['student' => $student, 'class' => $class] = mixedSourceBalanceSetup();

    app(PaymentService::class)->settleAndFinish($student, $class, $this->admin, 'refund');

    $refunds = PaymentRefund::query()->where('student_id', $student->id)->get();

    expect($refunds)->toHaveCount(1)
        ->and($refunds->first()->refundable_lessons)->toBe(7)
        ->and((float) $refunds->first()->amount)->toBe(280.0)
        ->and(app(CreditLedgerService::class)->balanceFor($student->id, (int) $class->course_id))->toBe(0)
        ->and(StudentCreditLedger::query()->where([
            'student_id' => $student->id,
            'type' => LedgerType::Adjust->value,
            'lessons_delta' => -6,
            'remark' => '结课退费：非现金余额冲正作废',
        ])->exists())->toBeTrue();
});

test('refunding monthly collect reopens that installment', function () {
    // 老仓 Wave3 月缴退费用例：手改节数入账（无先考勤）便于 FIFO 算已消耗
    $this->travelTo('2026-04-15');

    $student = Student::create([
        'name' => '月缴退费学员',
        'parent_name' => '家长',
        'parent_phone' => '13100006666',
    ]);
    $course = Course::create([
        'name' => '月缴退费课程',
        'lesson_price' => 100,
        'total_lessons' => 6,
        'is_enrollable' => true,
    ]);
    $class = CourseClass::create([
        'course_id' => $course->id,
        'name' => '月缴退费班',
        'start_time' => '09:00',
        'end_time' => '10:30',
        'max_students' => 30,
        'class_dates' => [
            '2026-03-07', '2026-03-14', '2026-03-21',
            '2026-04-04', '2026-05-02', '2026-06-06',
        ],
        'status' => 'active',
    ]);
    DB::table('enrollments')->insert([
        'course_class_id' => $class->id,
        'course_id' => $course->id,
        'student_id' => $student->id,
        'status' => 'active',
        'payment_status' => 'pending_payment',
        'enrolled_at' => '2026-03-01',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $installments = app(InstallmentService::class)
        ->openPlan($student, $class, 100, $this->admin);
    $installment = $installments->firstWhere('installment_no', 1);

    app(InstallmentService::class)
        ->collect($installment, [
            'payment_method' => 'cash',
            'lessons' => 2,
            'amount' => 200,
        ], $this->admin);

    $receipt = Payment::query()->findOrFail($installment->fresh()->payment_id);

    actingAs($this->admin)
        ->post("/admin/billing/payments/{$receipt->id}/refund", [
            'remove_from_class' => false,
            'remark' => '测试退费重开月缴期',
        ])->assertRedirect();

    $installment->refresh();

    expect($installment->status)->toBe(InstallmentStatus::Pending)
        ->and($installment->payment_id)->toBeNull()
        ->and(PaymentInstallment::query()
            ->where('student_id', $student->id)
            ->where('status', InstallmentStatus::Cancelled->value)
            ->count())->toBe(0)
        ->and(PaymentInstallment::query()
            ->where('student_id', $student->id)
            ->whereIn('status', [
                InstallmentStatus::Pending->value,
                InstallmentStatus::Overdue->value,
            ])
            ->count())->toBe(4);
});
