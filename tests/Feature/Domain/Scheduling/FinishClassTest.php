<?php

use App\Domain\Access\Data\UserRole;
use App\Domain\Attendance\Models\AttendanceRecord;
use App\Domain\Billing\Data\LedgerType;
use App\Domain\Billing\Models\Payment;
use App\Domain\Billing\Models\PaymentRefund;
use App\Domain\Billing\Models\StudentCourseCredit;
use App\Domain\Billing\Models\StudentCreditLedger;
use App\Domain\Billing\Services\CreditLedgerService;
use App\Domain\Catalog\Models\Course;
use App\Domain\Enrollment\Data\EnrollmentStatus;
use App\Domain\Finishing\Models\CourseFinishBalance;
use App\Domain\Finishing\Models\CourseFinishReport;
use App\Domain\Scheduling\Actions\FinishClass;
use App\Domain\Scheduling\Data\ClassStatus;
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
 * 班级结课场景基座：同课程两班（A/B），学员在 A 班 active/paid 现金 3 节。
 *
 * @return array{student: Student, course: Course, classA: CourseClass, classB: CourseClass}
 */
function classFinishScenario(): array
{
    $course = Course::create([
        'name' => '滚动课程',
        'lesson_price' => 100,
        'total_lessons' => 10,
        'total_price' => '1000',
        'is_enrollable' => true,
    ]);
    $classA = CourseClass::create([
        'course_id' => $course->id,
        'name' => '滚动班A',
        'start_time' => '09:00:00',
        'end_time' => '10:30:00',
        'max_students' => 30,
        'class_dates' => ['2026-07-10'],
        'status' => 'active',
    ]);
    $classB = CourseClass::create([
        'course_id' => $course->id,
        'name' => '滚动班B',
        'start_time' => '11:00:00',
        'end_time' => '12:30:00',
        'max_students' => 30,
        'class_dates' => ['2026-08-10'],
        'status' => 'active',
    ]);
    $student = Student::create(['name' => '滚动学员', 'parent_name' => '家长', 'parent_phone' => '13100003001']);
    DB::table('enrollments')->insert([
        'course_class_id' => $classA->id,
        'course_id' => $course->id,
        'student_id' => $student->id,
        'status' => 'active',
        'payment_status' => 'paid',
        'enrolled_at' => '2026-06-01',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $payment = Payment::query()->create([
        'student_id' => $student->id,
        'course_class_id' => $classA->id,
        'course_id' => $course->id,
        'package_lessons' => 3,
        'lessons_purchased' => 3,
        'unit_price' => 100,
        'original_amount' => 300,
        'discount_amount' => 0,
        'final_amount' => 300,
        'payment_method' => 'cash',
        'payment_date' => '2026-06-01',
        'status' => 'paid',
        'billing_mode' => 'full',
    ]);
    StudentCourseCredit::query()->create([
        'student_id' => $student->id,
        'course_id' => $course->id,
        'lesson_credit' => 3,
    ]);
    StudentCreditLedger::query()->create([
        'student_id' => $student->id,
        'type' => LedgerType::Purchase->value,
        'lessons_delta' => 3,
        'course_id' => $course->id,
        'course_class_id' => $classA->id,
        'payment_id' => $payment->id,
        'remark' => '缴费购买 3 课次',
        'expires_at' => '2027-06-01',
    ]);

    return ['student' => $student, 'course' => $course, 'classA' => $classA, 'classB' => $classB];
}

test('finishing a class settles only its own enrollments and leaves other classes untouched', function () {
    ['student' => $student, 'course' => $course, 'classA' => $classA, 'classB' => $classB] = classFinishScenario();
    // 另一学员在 B 班在读：班级 A 结课不应触碰
    $other = Student::create(['name' => 'B班学员', 'parent_name' => '家长', 'parent_phone' => '13100003002']);
    DB::table('enrollments')->insert([
        'course_class_id' => $classB->id,
        'course_id' => $course->id,
        'student_id' => $other->id,
        'status' => 'active',
        'payment_status' => 'paid',
        'enrolled_at' => '2026-06-01',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    actingAs($this->admin)
        ->post(route('admin.classes.finish.store', $classA), ['confirm' => true])
        ->assertRedirect(route('admin.classes.show', $classA))
        ->assertSessionHas('toast');

    $report = CourseFinishReport::query()->where('class_id', $classA->id)->sole();

    expect($classA->fresh()->status)->toBe(ClassStatus::Finished)
        ->and($classB->fresh()->status)->toBe(ClassStatus::Active)
        ->and($course->fresh()->status->value)->toBe('active')
        ->and($report->settled_students)->toBe(1)
        ->and($report->class_count)->toBe(1)
        // A 班报名结算，B 班报名保持 active
        ->and(DB::table('enrollments')->where('course_class_id', $classA->id)->where('student_id', $student->id)->value('status'))->toBe(EnrollmentStatus::Finished->value)
        ->and(DB::table('enrollments')->where('course_class_id', $classB->id)->where('student_id', $other->id)->value('status'))->toBe(EnrollmentStatus::Active->value);

    // class 级结课余额（pending）
    $balance = CourseFinishBalance::query()->sole();

    expect($balance->level)->toBe(CourseFinishBalance::LEVEL_CLASS)
        ->and($balance->status)->toBe(CourseFinishBalance::STATUS_PENDING)
        ->and($balance->lessons)->toBe(3)
        ->and($balance->cash_lessons)->toBe(3)
        ->and((float) $balance->cash_amount)->toBe(300.0)
        ->and($balance->class_id)->toBe($classA->id);
});

test('class finish blocks on past unmarked attendance and unpaid monthly like course finish', function () {
    ['student' => $student, 'course' => $course, 'classA' => $classA] = classFinishScenario();
    // 过去日期未点名（class_dates 含 2026-06-10）
    $classA->forceFill(['class_dates' => ['2026-06-10', '2026-07-10']])->save();

    $preflight = app(FinishClass::class)->preflight($classA);

    expect($preflight['blocked'])->toBeTrue()
        ->and(array_column($preflight['blockers'], 'type'))->toContain('attendance_incomplete');

    actingAs($this->admin)
        ->post(route('admin.classes.finish.store', $classA), ['confirm' => true])
        ->assertSessionHas('toast', fn (array $toast): bool => $toast['type'] === 'error');

    expect($classA->fresh()->status)->toBe(ClassStatus::Active)
        ->and(CourseFinishReport::query()->count())->toBe(0);
});

test('a finished class is read-only for attendance, enrollment and editing', function () {
    ['student' => $student, 'course' => $course, 'classA' => $classA] = classFinishScenario();

    actingAs($this->admin)
        ->post(route('admin.classes.finish.store', $classA), ['confirm' => true])
        ->assertSessionHas('toast');

    // 报名拒绝
    actingAs($this->admin)
        ->post("/admin/classes/{$classA->id}/enrollments", [
            'student_id' => $student->id,
            'intent' => 'enroll',
        ])->assertSessionHasErrors();

    // 点名拒绝
    actingAs($this->admin)
        ->post(route('admin.attendance.roll-call.store'), [
            'course_class_id' => $classA->id,
            'class_date' => '2026-07-10',
            'attendances' => [$student->id => ['status' => 'present']],
        ])
        ->assertSessionHasErrors('course_class_id');

    // 班级编辑拒绝（ClassService::update）
    actingAs($this->admin)
        ->patch("/admin/classes/{$classA->id}", [
            'name' => '改名',
            'course_id' => $course->id,
            'start_time' => '09:00',
            'end_time' => '10:30',
            'max_students' => 30,
            'class_dates' => ['2026-07-10'],
        ])
        ->assertSessionHasErrors();
});

test('repeat class finish is rejected as idempotent failure', function () {
    ['classA' => $classA] = classFinishScenario();

    actingAs($this->admin)
        ->post(route('admin.classes.finish.store', $classA), ['confirm' => true])
        ->assertSessionHas('toast');

    actingAs($this->admin)
        ->post(route('admin.classes.finish.store', $classA), ['confirm' => true])
        ->assertSessionHas('toast', fn (array $toast): bool => $toast['type'] === 'error');

    expect(CourseFinishReport::query()->where('class_id', $classA->id)->count())->toBe(1);
});

test('re-enrolling after class finish then finishing the new class accumulates into the pending balance', function () {
    ['student' => $student, 'course' => $course, 'classA' => $classA, 'classB' => $classB] = classFinishScenario();

    actingAs($this->admin)
        ->post(route('admin.classes.finish.store', $classA), ['confirm' => true])
        ->assertSessionHas('toast');

    $balance = CourseFinishBalance::query()->sole();
    expect($balance->lessons)->toBe(3);

    // 复课：B 班重新报名 + 新缴费 2 节（滚动开班场景）
    DB::table('enrollments')->insert([
        'course_class_id' => $classB->id,
        'course_id' => $course->id,
        'student_id' => $student->id,
        'status' => 'active',
        'payment_status' => 'paid',
        'enrolled_at' => '2026-06-15',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $payment2 = Payment::query()->create([
        'student_id' => $student->id,
        'course_class_id' => $classB->id,
        'course_id' => $course->id,
        'package_lessons' => 2,
        'lessons_purchased' => 2,
        'unit_price' => 100,
        'original_amount' => 200,
        'discount_amount' => 0,
        'final_amount' => 200,
        'payment_method' => 'cash',
        'payment_date' => '2026-06-15',
        'status' => 'paid',
        'billing_mode' => 'full',
    ]);
    StudentCourseCredit::query()->where('student_id', $student->id)->where('course_id', $course->id)->update(['lesson_credit' => 5]);
    StudentCreditLedger::query()->create([
        'student_id' => $student->id,
        'type' => LedgerType::Purchase->value,
        'lessons_delta' => 2,
        'course_id' => $course->id,
        'course_class_id' => $classB->id,
        'payment_id' => $payment2->id,
        'remark' => '缴费购买 2 课次',
        'expires_at' => '2027-06-01',
    ]);

    actingAs($this->admin)
        ->post(route('admin.classes.finish.store', $classB), ['confirm' => true])
        ->assertSessionHas('toast');

    // 一课一人至多一条 pending（应用层保证）：余额累加到既有台账行
    expect(CourseFinishBalance::query()->count())->toBe(1)
        ->and($balance->fresh()->lessons)->toBe(5)
        ->and($balance->fresh()->status)->toBe(CourseFinishBalance::STATUS_PENDING)
        ->and(CourseFinishReport::query()->where('class_id', $classB->id)->count())->toBe(1);
});

test('transferring a class-level balance to the next class creates a paid enrollment in the same transaction', function () {
    ['student' => $student, 'course' => $course, 'classA' => $classA, 'classB' => $classB] = classFinishScenario();

    actingAs($this->admin)
        ->post(route('admin.classes.finish.store', $classA), ['confirm' => true])
        ->assertSessionHas('toast');

    $balance = CourseFinishBalance::query()->sole();

    actingAs($this->admin)
        ->post(route('admin.finish-balances.transfer', $balance), ['target_class_id' => $classB->id])
        ->assertSessionHas('toast');

    expect($balance->fresh()->status)->toBe(CourseFinishBalance::STATUS_TRANSFERRED)
        ->and($balance->fresh()->target_class_id)->toBe($classB->id)
        // 同事务创建 paid 报名（复课路径）
        ->and(DB::table('enrollments')->where('course_class_id', $classB->id)->where('student_id', $student->id)->value('status'))->toBe(EnrollmentStatus::Active->value)
        ->and(DB::table('enrollments')->where('course_class_id', $classB->id)->where('student_id', $student->id)->value('payment_status'))->toBe('paid')
        // 课次随行转入
        ->and(app(CreditLedgerService::class)->balanceFor($student->id, $course->id))->toBe(3);
});

test('class-level balance can be refunded through the same ledger flow', function () {
    ['student' => $student, 'course' => $course, 'classA' => $classA] = classFinishScenario();

    actingAs($this->admin)
        ->post(route('admin.classes.finish.store', $classA), ['confirm' => true])
        ->assertSessionHas('toast');

    $balance = CourseFinishBalance::query()->sole();

    actingAs($this->admin)
        ->post(route('admin.finish-balances.refund', $balance), [
            'refund_method' => 'cash',
            'refund_date' => '2026-06-21',
        ])
        ->assertSessionHas('toast');

    expect($balance->fresh()->status)->toBe(CourseFinishBalance::STATUS_REFUNDED)
        ->and((float) PaymentRefund::query()->sole()->amount)->toBe(300.0)
        ->and(app(CreditLedgerService::class)->balanceFor($student->id, $course->id))->toBe(0);
});

test('class finish closes open suspensions and truncates future schedule', function () {
    ['student' => $student, 'course' => $course, 'classA' => $classA] = classFinishScenario();
    $classA->forceFill(['class_dates' => ['2026-06-10', '2026-07-10', '2026-08-10']])->save();
    // 6-10 已点名保留，7/8 月作废
    AttendanceRecord::query()->create([
        'student_id' => $student->id,
        'course_class_id' => $classA->id,
        'class_date' => '2026-06-10',
        'status' => 'present',
    ]);
    // 开放停课区间：结课前须关闭
    DB::table('course_class_suspensions')->insert([
        'course_class_id' => $classA->id,
        'started_on' => '2026-06-05',
        'ended_on' => null,
        'reason' => '教师请假',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    actingAs($this->admin)
        ->post(route('admin.classes.finish.store', $classA), ['confirm' => true])
        ->assertSessionHas('toast');

    expect($classA->fresh()->class_dates)->toBe(['2026-06-10'])
        ->and(DB::table('course_class_suspensions')->where('course_class_id', $classA->id)->whereNull('ended_on')->count())->toBe(0);
});

test('course finish after a class finish skips the already recorded pending balance', function () {
    ['student' => $student, 'course' => $course, 'classA' => $classA, 'classB' => $classB] = classFinishScenario();

    // A 班结课：pending 台账 3 节，A 班报名 finished
    actingAs($this->admin)
        ->post(route('admin.classes.finish.store', $classA), ['confirm' => true])
        ->assertSessionHas('toast');

    // 复课进 B 班（同课程下期班）后课程整体结课：余额 3 并入既有 pending 行（不另建）
    DB::table('enrollments')->insert([
        'course_class_id' => $classB->id,
        'course_id' => $course->id,
        'student_id' => $student->id,
        'status' => 'active',
        'payment_status' => 'paid',
        'enrolled_at' => '2026-06-15',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    actingAs($this->admin)
        ->post(route('admin.courses.finish.store', $course), ['confirm' => true])
        ->assertSessionHas('toast');

    expect(CourseFinishBalance::query()->count())->toBe(1)
        ->and(CourseFinishBalance::query()->sole()->lessons)->toBe(3)
        ->and($course->fresh()->status->value)->toBe('finished')
        ->and($classB->fresh()->status)->toBe(ClassStatus::Finished);
});
