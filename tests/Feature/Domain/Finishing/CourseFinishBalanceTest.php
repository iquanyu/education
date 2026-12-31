<?php

use App\Domain\Access\Data\UserRole;
use App\Domain\Billing\Data\LedgerType;
use App\Domain\Billing\Models\Payment;
use App\Domain\Billing\Models\PaymentRefund;
use App\Domain\Billing\Models\StudentCourseCredit;
use App\Domain\Billing\Models\StudentCreditLedger;
use App\Domain\Billing\Services\CashDailyService;
use App\Domain\Billing\Services\CreditLedgerService;
use App\Domain\Billing\Services\OpeningCreditService;
use App\Domain\Catalog\Models\Course;
use App\Domain\Enrollment\Data\EnrollmentStatus;
use App\Domain\Finishing\Models\CourseFinishBalance;
use App\Domain\Finishing\Models\CourseFinishReport;
use App\Domain\Finishing\Services\CourseFinishBalanceService;
use App\Domain\Scheduling\Models\CourseClass;
use App\Domain\Student\Models\Student;
use App\Models\User;
use Illuminate\Support\Facades\DB;

use function Pest\Laravel\actingAs;

beforeEach(function () {
    $this->admin = User::factory()->role(UserRole::Admin)->create();
    $this->travelTo('2026-06-20 10:00:00');
});

/**
 * 老仓 finishBalanceScenario 移植：现金缴费 3 节 × ¥100 + paid 报名。
 *
 * @return array{student: Student, course: Course, class: CourseClass, payment: Payment}
 */
function finishBalanceScenario(int $lessons = 3, float $unitPrice = 100): array
{
    $course = Course::create([
        'name' => '余额处置课程',
        'lesson_price' => $unitPrice,
        'total_lessons' => $lessons,
        'total_price' => (string) ($lessons * $unitPrice),
        'is_enrollable' => true,
    ]);
    $class = CourseClass::create([
        'course_id' => $course->id,
        'name' => '余额处置班',
        'start_time' => '09:00:00',
        'end_time' => '10:30:00',
        'max_students' => 30,
        'class_dates' => ['2026-07-10'],
        'status' => 'active',
    ]);
    $student = Student::create(['name' => '余额学员', 'parent_name' => '家长', 'parent_phone' => '13100001001']);
    DB::table('enrollments')->insert([
        'course_class_id' => $class->id,
        'course_id' => $course->id,
        'student_id' => $student->id,
        'status' => 'active',
        'payment_status' => 'paid',
        'enrolled_at' => '2026-07-10',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $payment = Payment::query()->create([
        'student_id' => $student->id,
        'course_class_id' => $class->id,
        'course_id' => $course->id,
        'package_lessons' => $lessons,
        'lessons_purchased' => $lessons,
        'lessons_credited' => 0,
        'unit_price' => $unitPrice,
        'original_amount' => $lessons * $unitPrice,
        'discount_amount' => 0,
        'final_amount' => $lessons * $unitPrice,
        'payment_method' => 'cash',
        'payment_date' => '2026-06-01',
        'status' => 'paid',
        'billing_mode' => 'full',
    ]);

    StudentCourseCredit::query()->create([
        'student_id' => $student->id,
        'course_id' => $course->id,
        'lesson_credit' => $lessons,
    ]);

    StudentCreditLedger::query()->create([
        'student_id' => $student->id,
        'type' => LedgerType::Purchase->value,
        'lessons_delta' => $lessons,
        'course_id' => $course->id,
        'course_class_id' => $class->id,
        'payment_id' => $payment->id,
        'remark' => "缴费购买 {$lessons} 课次",
        'expires_at' => '2027-06-01',
    ]);

    return ['student' => $student, 'course' => $course, 'class' => $class, 'payment' => $payment];
}

function finishBalanceTargetClass(float $unitPrice = 100): CourseClass
{
    $course = Course::create([
        'name' => '余额转入课程',
        'lesson_price' => $unitPrice,
        'total_lessons' => 5,
        'is_enrollable' => true,
    ]);

    return CourseClass::create([
        'course_id' => $course->id,
        'name' => '余额转入班',
        'start_time' => '09:00:00',
        'end_time' => '10:30:00',
        'max_students' => 30,
        'class_dates' => ['2026-07-15'],
        'status' => 'active',
    ]);
}

function finishCourseNow(Course $course, User $admin): void
{
    test()->actingAs($admin)
        ->post(route('admin.courses.finish.store', $course), ['confirm' => true])
        ->assertSessionHas('toast');
}

test('finishing snapshots a cash balance per student and freezes its expiry', function () {
    ['student' => $student, 'course' => $course] = finishBalanceScenario(3, 100);
    finishCourseNow($course, $this->admin);

    $balance = CourseFinishBalance::query()->sole();

    expect($balance->lessons)->toBe(3)
        ->and($balance->cash_lessons)->toBe(3)
        ->and($balance->noncash_lessons)->toBe(0)
        ->and((float) $balance->cash_amount)->toBe(300.0)
        ->and($balance->status)->toBe(CourseFinishBalance::STATUS_PENDING)
        ->and($balance->level)->toBe(CourseFinishBalance::LEVEL_COURSE)
        ->and(StudentCreditLedger::query()->where('student_id', $student->id)->whereNotNull('expires_at')->count())->toBe(0);
});

test('transferring the finish balance moves every lesson to the target class', function () {
    ['student' => $student, 'course' => $course] = finishBalanceScenario(3, 100);
    $target = finishBalanceTargetClass(100);
    finishCourseNow($course, $this->admin);
    $balance = CourseFinishBalance::query()->sole();
    $credit = app(CreditLedgerService::class);

    actingAs($this->admin)
        ->post(route('admin.finish-balances.transfer', $balance), [
            'target_class_id' => $target->id,
        ])
        ->assertRedirect()
        ->assertSessionHas('toast');

    expect($balance->fresh()->status)->toBe(CourseFinishBalance::STATUS_TRANSFERRED)
        ->and($balance->fresh()->target_class_id)->toBe($target->id)
        ->and($credit->balanceFor($student->id, $course->id))->toBe(0)
        ->and($credit->balanceFor($student->id, (int) $target->course_id))->toBe(3);

    $this->assertDatabaseHas('enrollments', [
        'course_class_id' => $target->id,
        'student_id' => $student->id,
        'status' => EnrollmentStatus::Active->value,
    ]);
});

test('a transferred cash finish balance stays cash in the target course', function () {
    ['student' => $student, 'course' => $course, 'payment' => $payment] = finishBalanceScenario(3, 100);
    $target = finishBalanceTargetClass(100);
    finishCourseNow($course, $this->admin);
    $balance = CourseFinishBalance::query()->sole();
    $credit = app(CreditLedgerService::class);

    actingAs($this->admin)
        ->post(route('admin.finish-balances.transfer', $balance), [
            'target_class_id' => $target->id,
        ])
        ->assertRedirect()
        ->assertSessionHas('toast');

    $lots = $credit->remainingCreditLots($student->fresh(), (int) $target->course_id);

    expect($lots)->toHaveCount(1)
        ->and($lots[0]['source_kind'])->toBe('cash')
        ->and((float) $lots[0]['cash_amount'])->toBe(300.0)
        ->and($lots[0]['payment_id'])->toBe($payment->id)
        ->and($lots[0]['type'])->toBe('carry');

    // 目标课程再次结课时，余额仍应按现金口径入台账并可退现金
    finishCourseNow($target->course, $this->admin);

    $targetBalance = CourseFinishBalance::query()->where('course_id', $target->course_id)->sole();

    expect((int) $targetBalance->lessons)->toBe(3)
        ->and((int) $targetBalance->cash_lessons)->toBe(3)
        ->and((float) $targetBalance->cash_amount)->toBe(300.0);

    actingAs($this->admin)
        ->post(route('admin.finish-balances.refund', $targetBalance), [
            'refund_method' => 'cash',
            'refund_date' => '2026-06-21',
        ])
        ->assertRedirect()
        ->assertSessionHas('toast');

    expect((float) PaymentRefund::query()->sole()->amount)->toBe(300.0);
});

test('transferring into an existing enrollment keeps its original enrolled date', function () {
    ['student' => $student, 'course' => $course] = finishBalanceScenario(3, 100);
    $target = finishBalanceTargetClass(100);
    DB::table('enrollments')->insert([
        'course_class_id' => $target->id,
        'course_id' => $target->course_id,
        'student_id' => $student->id,
        'status' => 'dropped',
        'enrolled_at' => '2026-03-01',
        'confirmed_at' => '2026-03-01',
        'payment_status' => 'pending_payment',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    finishCourseNow($course, $this->admin);
    $balance = CourseFinishBalance::query()->sole();

    actingAs($this->admin)
        ->post(route('admin.finish-balances.transfer', $balance), [
            'target_class_id' => $target->id,
        ])
        ->assertRedirect()
        ->assertSessionHas('toast');

    $pivot = DB::table('enrollments')
        ->where('course_class_id', $target->id)
        ->where('student_id', $student->id)
        ->first();

    expect(substr((string) $pivot->enrolled_at, 0, 10))->toBe('2026-03-01')
        ->and(substr((string) $pivot->confirmed_at, 0, 10))->toBe('2026-03-01')
        ->and($pivot->status)->toBe('active')
        ->and($pivot->payment_status)->toBe('paid');
});

test('refunding the finish balance issues an independent cash voucher and clears the balance', function () {
    ['student' => $student, 'course' => $course, 'payment' => $payment] = finishBalanceScenario(3, 100);
    finishCourseNow($course, $this->admin);
    $balance = CourseFinishBalance::query()->sole();

    actingAs($this->admin)
        ->post(route('admin.finish-balances.refund', $balance), [
            'refund_method' => 'cash',
            'refund_date' => '2026-06-21',
        ])
        ->assertRedirect()
        ->assertSessionHas('toast');

    $refund = PaymentRefund::query()->sole();

    expect((float) $refund->amount)->toBe(300.0)
        ->and($refund->payment_id)->toBeNull()
        ->and($refund->refundable_lessons)->toBe(3)
        ->and($refund->source_type->value)->toBe('course_finish_balance')
        ->and($refund->course_finish_balance_id)->toBe($balance->id)
        ->and($refund->voucher_no)->toStartWith('RF')
        ->and($balance->fresh()->status)->toBe(CourseFinishBalance::STATUS_REFUNDED)
        ->and(app(CreditLedgerService::class)->balanceFor($student->id, $course->id))->toBe(0)
        ->and($payment->fresh()->status->value)->toBe('paid')
        ->and((float) ($payment->fresh()->refunded_amount ?? 0))->toBe(0.0);
});

test('a non-cash finish balance is reversed without issuing a cash voucher', function () {
    ['student' => $student, 'course' => $course, 'class' => $class] = finishBalanceScenario(1, 100);

    app(OpeningCreditService::class)->storeByLessons($student, $course->id, 2, '补录课次', '2026-06-05', $this->admin);

    finishCourseNow($course, $this->admin);
    $balance = CourseFinishBalance::query()->sole();

    expect($balance->cash_lessons)->toBe(1)
        ->and($balance->noncash_lessons)->toBe(2)
        ->and((float) $balance->cash_amount)->toBe(100.0);

    actingAs($this->admin)
        ->post(route('admin.finish-balances.refund', $balance), [
            'refund_method' => 'cash',
            'refund_date' => '2026-06-21',
        ])
        ->assertRedirect()
        ->assertSessionHas('toast');

    expect(PaymentRefund::query()->count())->toBe(1)
        ->and((float) PaymentRefund::query()->sole()->amount)->toBe(100.0)
        ->and($balance->fresh()->status)->toBe(CourseFinishBalance::STATUS_REFUNDED)
        ->and(app(CreditLedgerService::class)->balanceFor($student->id, $course->id))->toBe(0);
});

test('a course finish refund shows in the cash daily report with the dedicated label', function () {
    ['course' => $course] = finishBalanceScenario(2, 100);
    finishCourseNow($course, $this->admin);
    $balance = CourseFinishBalance::query()->sole();

    actingAs($this->admin)
        ->post(route('admin.finish-balances.refund', $balance), [
            'refund_method' => 'cash',
            'refund_date' => '2026-06-21',
        ])
        ->assertSessionHas('toast');

    $refund = PaymentRefund::query()->sole();
    $report = app(CashDailyService::class)->build('2026-06-21');

    expect($report['summary']['refund_total'])->toBe(200.0)
        ->and($report['refunds'][0]['payment_id'])->toBeNull()
        ->and($report['refunds'][0]['voucher_no'])->toBe($refund->voucher_no);

    // 页面口径：收费日报退款明细展示独立凭证与「结课余额退款」标签
    actingAs($this->admin)
        ->get(route('admin.billing.cash-daily.index', ['date' => '2026-06-21']))
        ->assertOk()
        ->assertSee($refund->voucher_no)
        ->assertSee('结课余额退款');
});

test('multiple cash sources are combined into one finish refund without changing original payments', function () {
    ['student' => $student, 'course' => $course, 'class' => $class, 'payment' => $firstPayment] = finishBalanceScenario(3, 100);

    $secondPayment = Payment::query()->create([
        'student_id' => $student->id,
        'course_class_id' => $class->id,
        'course_id' => $course->id,
        'package_lessons' => 2,
        'lessons_purchased' => 2,
        'lessons_credited' => 0,
        'unit_price' => 100,
        'original_amount' => 200,
        'discount_amount' => 0,
        'final_amount' => 200,
        'payment_method' => 'cash',
        'payment_date' => '2026-06-02',
        'status' => 'paid',
        'billing_mode' => 'full',
    ]);

    StudentCourseCredit::query()
        ->where('student_id', $student->id)
        ->where('course_id', $course->id)
        ->update(['lesson_credit' => 5]);

    StudentCreditLedger::query()->create([
        'student_id' => $student->id,
        'type' => LedgerType::Purchase->value,
        'lessons_delta' => 2,
        'course_id' => $course->id,
        'course_class_id' => $class->id,
        'payment_id' => $secondPayment->id,
        'remark' => '缴费购买 2 课次',
        'expires_at' => '2027-06-01',
    ]);

    finishCourseNow($course, $this->admin);
    $balance = CourseFinishBalance::query()->sole();

    actingAs($this->admin)
        ->post(route('admin.finish-balances.refund', $balance), [
            'refund_method' => 'cash',
            'refund_date' => '2026-06-21',
        ])
        ->assertSessionHas('toast');

    $refund = PaymentRefund::query()->sole();

    expect((float) $refund->amount)->toBe(500.0)
        ->and($refund->payment_id)->toBeNull()
        ->and($refund->refundable_lessons)->toBe(5)
        ->and($firstPayment->fresh()->status->value)->toBe('paid')
        ->and($secondPayment->fresh()->status->value)->toBe('paid')
        ->and(app(CreditLedgerService::class)->balanceFor($student->id, $course->id))->toBe(0);

    expect(StudentCreditLedger::query()
        ->where('student_id', $student->id)
        ->where('type', LedgerType::Refund->value)
        ->count())->toBe(2);
});

test('an inactive target course rejects a finish balance transfer without side effects', function () {
    ['student' => $student, 'course' => $course] = finishBalanceScenario(3, 100);
    $target = finishBalanceTargetClass(100);
    $target->course->update(['status' => 'finished']);
    finishCourseNow($course, $this->admin);
    $balance = CourseFinishBalance::query()->sole();

    actingAs($this->admin)
        ->post(route('admin.finish-balances.transfer', $balance), [
            'target_class_id' => $target->id,
        ])
        ->assertSessionHasErrors('course');

    expect($balance->fresh()->status)->toBe(CourseFinishBalance::STATUS_PENDING)
        ->and(app(CreditLedgerService::class)->balanceFor($student->id, $course->id))->toBe(3);

    $this->assertDatabaseMissing('enrollments', [
        'course_class_id' => $target->id,
        'student_id' => $student->id,
    ]);
});

test('a handled finish balance cannot be transferred or refunded twice', function () {
    ['course' => $course] = finishBalanceScenario(3, 100);
    $target = finishBalanceTargetClass(100);
    finishCourseNow($course, $this->admin);
    $balance = CourseFinishBalance::query()->sole();

    actingAs($this->admin)
        ->post(route('admin.finish-balances.transfer', $balance), [
            'target_class_id' => $target->id,
        ])
        ->assertSessionHas('toast');

    actingAs($this->admin)
        ->post(route('admin.finish-balances.refund', $balance), [
            'refund_method' => 'cash',
            'refund_date' => '2026-06-21',
        ])
        ->assertSessionHas('toast', fn (array $toast): bool => $toast['type'] === 'error');

    expect(PaymentRefund::query()->count())->toBe(0)
        ->and($balance->fresh()->status)->toBe(CourseFinishBalance::STATUS_TRANSFERRED);
});

test('reconciling resyncs a pending balance whose credit changed after finishing', function () {
    ['student' => $student, 'course' => $course] = finishBalanceScenario(3, 100);
    finishCourseNow($course, $this->admin);
    $balance = CourseFinishBalance::query()->sole();
    $service = app(CourseFinishBalanceService::class);

    // 结课后余额被外部修复（如数据订正）改动：补录 2 节但台账仍是 3 节
    StudentCreditLedger::query()->create([
        'student_id' => $student->id,
        'type' => LedgerType::Opening->value,
        'lessons_delta' => 2,
        'course_id' => $course->id,
        'course_class_id' => null,
        'remark' => '结课后数据订正',
        'created_by' => $this->admin->id,
    ]);
    StudentCourseCredit::query()
        ->where('student_id', $student->id)
        ->where('course_id', $course->id)
        ->update(['lesson_credit' => 5]);

    actingAs($this->admin)
        ->post(route('admin.finish-balances.refund', $balance), [
            'refund_method' => 'cash',
            'refund_date' => '2026-06-21',
        ])
        ->assertSessionHas('toast', fn (array $toast): bool => $toast['type'] === 'error');

    // 预览模式不写库
    expect($service->reconcilePending(false))->toHaveCount(1)
        ->and($balance->fresh()->lessons)->toBe(3);

    $rows = $service->reconcilePending(true);

    expect($rows[0]['action'])->toBe('resync')
        ->and($rows[0]['current_balance'])->toBe(5);

    $fresh = $balance->fresh();

    expect((int) $fresh->lessons)->toBe(5)
        ->and((int) $fresh->cash_lessons)->toBe(3)
        ->and((int) $fresh->noncash_lessons)->toBe(2)
        ->and((float) $fresh->cash_amount)->toBe(300.0)
        ->and($fresh->status)->toBe(CourseFinishBalance::STATUS_PENDING);

    // 修复后可正常退费
    actingAs($this->admin)
        ->post(route('admin.finish-balances.refund', $balance), [
            'refund_method' => 'cash',
            'refund_date' => '2026-06-21',
        ])
        ->assertSessionHas('toast');

    expect((float) PaymentRefund::query()->sole()->amount)->toBe(300.0)
        ->and(app(CreditLedgerService::class)->balanceFor($student->id, $course->id))->toBe(0);
});

test('reconciling voids a pending balance that no longer has any credit', function () {
    ['student' => $student, 'course' => $course] = finishBalanceScenario(3, 100);
    finishCourseNow($course, $this->admin);
    $balance = CourseFinishBalance::query()->sole();

    StudentCourseCredit::query()
        ->where('student_id', $student->id)
        ->where('course_id', $course->id)
        ->update(['lesson_credit' => 0]);

    $rows = app(CourseFinishBalanceService::class)->reconcilePending(true);

    expect($rows[0]['action'])->toBe('void')
        ->and($balance->fresh()->status)->toBe(CourseFinishBalance::STATUS_VOID)
        ->and(PaymentRefund::query()->count())->toBe(0);
});

test('reconciling only reports a balance whose ledger cannot explain the credit', function () {
    ['student' => $student, 'course' => $course] = finishBalanceScenario(3, 100);
    finishCourseNow($course, $this->admin);
    $balance = CourseFinishBalance::query()->sole();

    // 余额被直接改动但没有对应流水
    StudentCourseCredit::query()
        ->where('student_id', $student->id)
        ->where('course_id', $course->id)
        ->update(['lesson_credit' => 5]);

    $rows = app(CourseFinishBalanceService::class)->reconcilePending(true);

    expect($rows[0]['action'])->toBe('manual')
        ->and((int) $balance->fresh()->lessons)->toBe(3)
        ->and($balance->fresh()->status)->toBe(CourseFinishBalance::STATUS_PENDING);
});

test('an opening ledger linked to a paid payment keeps its cash value at course finish', function () {
    ['student' => $student, 'course' => $course, 'class' => $class] = finishBalanceScenario(35, 40);

    // 历史回算场景：估购 35 − 估耗 4 = opening +31，关联已实收的现金缴费单
    StudentCreditLedger::query()
        ->where('student_id', $student->id)
        ->update([
            'type' => LedgerType::Opening->value,
            'lessons_delta' => 31,
            'remark' => '系统回算：估购35−估耗4',
        ]);
    StudentCourseCredit::query()
        ->where('student_id', $student->id)
        ->where('course_id', $course->id)
        ->update(['lesson_credit' => 7]);
    StudentCreditLedger::query()->create([
        'student_id' => $student->id,
        'type' => LedgerType::Consume->value,
        'lessons_delta' => -24,
        'course_id' => $course->id,
        'course_class_id' => $class->id,
        'remark' => '考勤扣次',
    ]);

    finishCourseNow($course, $this->admin);

    $balance = CourseFinishBalance::query()->sole();

    expect($balance->lessons)->toBe(7)
        ->and($balance->cash_lessons)->toBe(7)
        ->and($balance->noncash_lessons)->toBe(0)
        ->and((float) $balance->cash_amount)->toBe(280.0);
});

test('an opening ledger without a payment stays non-cash at course finish', function () {
    ['student' => $student, 'course' => $course] = finishBalanceScenario(3, 100);

    StudentCreditLedger::query()
        ->where('student_id', $student->id)
        ->update([
            'type' => LedgerType::Opening->value,
            'payment_id' => null,
            'remark' => '暑假剩余',
        ]);

    finishCourseNow($course, $this->admin);

    $balance = CourseFinishBalance::query()->sole();

    expect($balance->lessons)->toBe(3)
        ->and($balance->cash_lessons)->toBe(0)
        ->and($balance->noncash_lessons)->toBe(3)
        ->and((float) $balance->cash_amount)->toBe(0.0);
});

test('course finish backfills an individually finished students positive cash balance without mixing report totals', function () {
    ['student' => $active, 'course' => $course, 'class' => $class] = finishBalanceScenario(3, 100);
    $finished = Student::create(['name' => '已结课学员', 'parent_name' => '家长', 'parent_phone' => '13100001002']);
    DB::table('enrollments')->insert([
        'course_class_id' => $class->id,
        'course_id' => $course->id,
        'student_id' => $finished->id,
        'status' => 'finished',
        'enrolled_at' => '2026-06-01',
        'payment_status' => 'paid',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $payment = Payment::query()->create([
        'student_id' => $finished->id,
        'course_class_id' => $class->id,
        'course_id' => $course->id,
        'package_lessons' => 35,
        'lessons_purchased' => 35,
        'lessons_credited' => 0,
        'unit_price' => 40,
        'original_amount' => 1400,
        'discount_amount' => 0,
        'final_amount' => 1400,
        'payment_method' => 'wechat',
        'payment_date' => '2026-06-01',
        'status' => 'paid',
        'billing_mode' => 'full',
    ]);
    StudentCourseCredit::query()->create([
        'student_id' => $finished->id,
        'course_id' => $course->id,
        'lesson_credit' => 8,
    ]);
    StudentCreditLedger::query()->create([
        'student_id' => $finished->id,
        'type' => LedgerType::Opening->value,
        'lessons_delta' => 33,
        'course_id' => $course->id,
        'course_class_id' => $class->id,
        'payment_id' => $payment->id,
        'remark' => '系统回算：估购35−估耗2',
    ]);
    StudentCreditLedger::query()->create([
        'student_id' => $finished->id,
        'type' => LedgerType::Consume->value,
        'lessons_delta' => -25,
        'course_id' => $course->id,
        'course_class_id' => $class->id,
        'remark' => '考勤扣次',
    ]);

    finishCourseNow($course, $this->admin);

    $report = CourseFinishReport::query()->sole();
    $activeBalance = CourseFinishBalance::query()->where('student_id', $active->id)->sole();
    $finishedBalance = CourseFinishBalance::query()->where('student_id', $finished->id)->sole();

    expect(CourseFinishBalance::query()->count())->toBe(2)
        ->and($finishedBalance->lessons)->toBe(8)
        ->and($finishedBalance->cash_lessons)->toBe(8)
        ->and($finishedBalance->noncash_lessons)->toBe(0)
        ->and((float) $finishedBalance->cash_amount)->toBe(320.0)
        ->and($finishedBalance->status)->toBe(CourseFinishBalance::STATUS_PENDING)
        ->and((float) $activeBalance->cash_amount)->toBe(300.0)
        // 本次结算汇总仍只统计 active 学员，历史单人结课余额单列
        ->and($report->settled_students)->toBe(1)
        ->and($report->carried_lessons)->toBe(3)
        ->and($report->balance_students)->toBe(1)
        ->and($report->balance_lessons)->toBe(3)
        ->and((float) $report->balance_cash_amount)->toBe(300.0)
        ->and($report->stats['pre_finished_balances'])->toHaveCount(1)
        ->and($report->stats['pre_finished_balances'][0]['student_id'])->toBe($finished->id)
        ->and($report->stats['pre_finished_balances'][0]['lessons'])->toBe(8);

    $refund = app(CourseFinishBalanceService::class)->refund(
        $finishedBalance,
        'cash',
        '2026-06-20',
        (int) $this->admin->id,
    );

    expect($refund)->not->toBeNull()
        ->and((float) $refund->amount)->toBe(320.0)
        ->and($finishedBalance->fresh()->status)->toBe(CourseFinishBalance::STATUS_REFUNDED)
        ->and(app(CreditLedgerService::class)->balanceFor($finished->id, $course->id))->toBe(0);
});

test('course finish skips non-positive and already recorded pre-finished balances', function () {
    ['student' => $active, 'course' => $course, 'class' => $class] = finishBalanceScenario(3, 100);
    $zero = Student::create(['name' => '零余额学员', 'parent_name' => '家长', 'parent_phone' => '13100001003']);
    $negative = Student::create(['name' => '欠费学员', 'parent_name' => '家长', 'parent_phone' => '13100001004']);
    $existing = Student::create(['name' => '已有台账学员', 'parent_name' => '家长', 'parent_phone' => '13100001005']);

    foreach ([$zero, $negative, $existing] as $student) {
        DB::table('enrollments')->insert([
            'course_class_id' => $class->id,
            'course_id' => $course->id,
            'student_id' => $student->id,
            'status' => 'finished',
            'enrolled_at' => '2026-06-01',
            'payment_status' => 'paid',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    StudentCourseCredit::query()->insert([
        ['student_id' => $zero->id, 'course_id' => $course->id, 'lesson_credit' => 0],
        ['student_id' => $negative->id, 'course_id' => $course->id, 'lesson_credit' => -2],
        ['student_id' => $existing->id, 'course_id' => $course->id, 'lesson_credit' => 2],
    ]);
    // 已有台账只用于验证不重复补录；其报告归属不影响本课程的余额去重判断
    $otherCourse = Course::create([
        'name' => '既有台账归属课程',
        'lesson_price' => 100,
        'total_lessons' => 5,
        'is_enrollable' => true,
    ]);
    $existingReport = CourseFinishReport::query()->create([
        'course_id' => $otherCourse->id,
        'finished_at' => now(),
        'finished_by' => $this->admin->id,
        'class_count' => 0,
        'settled_students' => 0,
    ]);
    CourseFinishBalance::query()->create([
        'report_id' => $existingReport->id,
        'course_id' => $course->id,
        'student_id' => $existing->id,
        'class_id' => $class->id,
        'lessons' => 2,
        'cash_lessons' => 0,
        'noncash_lessons' => 2,
        'cash_amount' => 0,
        'source_snapshot' => [],
        'status' => CourseFinishBalance::STATUS_PENDING,
        'level' => CourseFinishBalance::LEVEL_COURSE,
    ]);

    finishCourseNow($course, $this->admin);

    $report = CourseFinishReport::query()->latest('id')->firstOrFail();

    expect(CourseFinishBalance::query()->count())->toBe(2)
        ->and(CourseFinishBalance::query()->where('student_id', $existing->id)->count())->toBe(1)
        ->and(CourseFinishBalance::query()->whereIn('student_id', [$zero->id, $negative->id])->count())->toBe(0)
        ->and($report->stats['pre_finished_balances'])->toBe([])
        ->and($report->settled_students)->toBe(1)
        ->and($report->balance_students)->toBe(1);
});

test('优惠赠送课次不退现金：实付÷原单价=实购，剩余超出部分无现金', function () {
    // 单价 ¥40，实付 ¥1200 买 35 节（优惠 ¥200）：实购 30 节、赠送 5 节
    $course = Course::create(['name' => '优惠赠送课程', 'lesson_price' => 40, 'total_lessons' => 35, 'is_enrollable' => true]);
    $class = CourseClass::create([
        'course_id' => $course->id, 'name' => '优惠赠送班',
        'start_time' => '09:00:00', 'end_time' => '10:30:00', 'max_students' => 30,
        'class_dates' => ['2026-07-10'], 'status' => 'active',
    ]);
    $student = Student::create(['name' => '优惠学员', 'parent_name' => '家长', 'parent_phone' => '13100001001']);
    DB::table('enrollments')->insert([
        'course_class_id' => $class->id, 'course_id' => $course->id, 'student_id' => $student->id,
        'status' => 'active', 'payment_status' => 'paid',
        'enrolled_at' => '2026-06-01', 'created_at' => now(), 'updated_at' => now(),
    ]);
    $payment = Payment::create([
        'student_id' => $student->id, 'course_class_id' => $class->id, 'course_id' => $course->id,
        'package_lessons' => 35, 'lessons_purchased' => 35, 'lessons_credited' => 0,
        'unit_price' => 40, 'original_amount' => 1400, 'discount_type' => 'amount', 'discount_amount' => 200,
        'final_amount' => 1200, 'payment_method' => 'wechat', 'payment_date' => '2026-06-01',
        'status' => 'paid', 'billing_mode' => 'full',
    ]);
    app(CreditLedgerService::class)->applyDelta(
        $student, LedgerType::Purchase, 35, $course->id,
        ['courseClassId' => $class->id, 'paymentId' => $payment->id, 'remark' => '优惠购买'],
    );

    // 消耗 31 节（先实购后赠送：30 实购 + 1 赠送），剩 4 节全为赠送 → 无现金
    $credits = app(CreditLedgerService::class);
    for ($i = 0; $i < 31; $i++) {
        $credits->applyDelta($student, LedgerType::Consume, -1, $course->id, ['courseClassId' => $class->id]);
    }

    $lots = $credits->remainingCreditLots($student, $course->id);
    expect(array_sum(array_column($lots, 'remaining')))->toBe(4)
        ->and(array_sum(array_column($lots, 'cash_lessons')))->toBe(0)
        ->and((float) array_sum(array_column($lots, 'cash_amount')))->toBe(0.0);

    // 对照：只消耗 20 节（优先扣实购）→ 剩 15 节中 10 实购 + 5 赠送
    $student2 = Student::create(['name' => '优惠学员乙', 'parent_name' => '家长', 'parent_phone' => '13100001002']);
    DB::table('enrollments')->insert([
        'course_class_id' => $class->id, 'course_id' => $course->id, 'student_id' => $student2->id,
        'status' => 'active', 'payment_status' => 'paid',
        'enrolled_at' => '2026-06-01', 'created_at' => now(), 'updated_at' => now(),
    ]);
    $payment2 = $payment->replicate()->fill(['student_id' => $student2->id]);
    $payment2->save();
    $credits->applyDelta(
        $student2, LedgerType::Purchase, 35, $course->id,
        ['courseClassId' => $class->id, 'paymentId' => $payment2->id, 'remark' => '优惠购买'],
    );
    for ($i = 0; $i < 20; $i++) {
        $credits->applyDelta($student2, LedgerType::Consume, -1, $course->id, ['courseClassId' => $class->id]);
    }
    $lots2 = $credits->remainingCreditLots($student2, $course->id);
    // 剩余 15 节 = 10 实购 + 5 赠送（消耗的 20 节优先扣实购）→ 现金 10×40
    expect(array_sum(array_column($lots2, 'remaining')))->toBe(15)
        ->and(array_sum(array_column($lots2, 'cash_lessons')))->toBe(10)
        ->and((float) array_sum(array_column($lots2, 'cash_amount')))->toBe(400.0);
});
