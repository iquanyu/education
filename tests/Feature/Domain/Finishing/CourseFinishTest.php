<?php

use App\Domain\Access\Data\UserRole;
use App\Domain\Attendance\Data\AttendanceStatus;
use App\Domain\Attendance\Models\AttendanceRecord;
use App\Domain\Attendance\Services\SyncsAttendanceConsumption;
use App\Domain\Billing\Data\BillingMode;
use App\Domain\Billing\Data\InstallmentStatus;
use App\Domain\Billing\Models\Payment;
use App\Domain\Billing\Models\PaymentInstallment;
use App\Domain\Billing\Models\StudentCourseCredit;
use App\Domain\Billing\Services\CreditLedgerService;
use App\Domain\Billing\Services\Installments\InstallmentService;
use App\Domain\Catalog\Data\CourseStatus;
use App\Domain\Catalog\Models\Course;
use App\Domain\Enrollment\Data\EnrollmentStatus;
use App\Domain\Faculty\Models\Teacher;
use App\Domain\Finishing\Models\CourseFinishReport;
use App\Domain\Scheduling\Data\ClassStatus;
use App\Domain\Scheduling\Models\CourseClass;
use App\Domain\Student\Models\Student;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;

use function Pest\Laravel\actingAs;

beforeEach(function () {
    $this->admin = User::factory()->role(UserRole::Admin)->create();
});

/**
 * 老仓 courseFinishClass 移植：手工建课 + 单日期班（¥100/节）。
 *
 * @param  list<string>  $dates
 * @return array{course: Course, class: CourseClass}
 */
function courseFinishClass(array $dates, float $lessonPrice = 100): array
{
    $course = Course::create([
        'name' => '结课测试课程',
        'lesson_price' => $lessonPrice,
        'total_lessons' => count($dates),
        'total_price' => (string) ($lessonPrice * count($dates)),
        'is_enrollable' => true,
    ]);
    $class = CourseClass::create([
        'course_id' => $course->id,
        'name' => '结课测试班',
        'start_time' => '09:00:00',
        'end_time' => '10:30:00',
        'max_students' => 30,
        'class_dates' => $dates,
        'status' => 'active',
    ]);

    return ['course' => $course, 'class' => $class];
}

/**
 * 老仓 courseFinishEnroll 移植：写 active/paid 报名。
 */
function courseFinishEnroll(CourseClass $class, Student $student, string $status = 'active'): void
{
    DB::table('enrollments')->insert([
        'course_class_id' => $class->id,
        'course_id' => $class->course_id,
        'student_id' => $student->id,
        'status' => $status,
        'payment_status' => 'paid',
        'enrolled_at' => $class->class_dates[0] ?? now()->toDateString(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

/**
 * 点名 + 考勤扣次（present 扣 1）。
 */
function courseFinishMarkAttendance(Student $student, CourseClass $class, string $date): AttendanceRecord
{
    $record = AttendanceRecord::query()->create([
        'student_id' => $student->id,
        'course_class_id' => $class->id,
        'class_date' => $date,
        'status' => AttendanceStatus::Present->value,
    ]);

    app(SyncsAttendanceConsumption::class)->sync($record);

    return $record;
}

test('finishing a course is blocked while a past class date has unmarked attendance', function () {
    $this->travelTo('2026-06-20 10:00:00');
    ['course' => $course, 'class' => $class] = courseFinishClass(['2026-06-10', '2026-07-10']);
    $student = Student::create(['name' => '在读学员', 'parent_name' => '家长', 'parent_phone' => '13100001111']);
    courseFinishEnroll($class, $student);

    actingAs($this->admin)
        ->post(route('admin.courses.finish.store', $course), ['confirm' => true])
        ->assertRedirect()
        ->assertSessionHas('toast');

    expect($course->fresh()->status)->toBe(CourseStatus::Active)
        ->and(CourseFinishReport::query()->count())->toBe(0)
        ->and($class->fresh()->class_dates)->toBe(['2026-06-10', '2026-07-10']);
});

test('finishing a course settles enrollments, voids future dates and writes an immutable report', function () {
    $this->travelTo('2026-06-20 10:00:00');
    ['course' => $course, 'class' => $class] = courseFinishClass(['2026-07-10', '2026-07-17']);
    $student = Student::create(['name' => '在读学员', 'parent_name' => '家长', 'parent_phone' => '13100002222']);
    courseFinishEnroll($class, $student);

    actingAs($this->admin)
        ->post(route('admin.courses.finish.store', $course), ['confirm' => true])
        ->assertRedirect(route('admin.courses.show', $course))
        ->assertSessionHas('toast');

    $report = CourseFinishReport::query()->sole();

    expect($course->fresh()->status)->toBe(CourseStatus::Finished)
        ->and($course->fresh()->finished_at)->not->toBeNull()
        ->and($course->fresh()->finished_by)->toBe($this->admin->id)
        ->and($course->fresh()->end_date?->toDateString())->toBe('2026-06-20')
        ->and((float) $report->collected_amount)->toBe(0.0)
        ->and($report->settled_students)->toBe(1)
        ->and($report->voided_schedules)->toBe(2)
        ->and($report->balance_students)->toBe(0)
        ->and(Payment::query()->count())->toBe(0)
        ->and($class->fresh()->class_dates)->toBe([])
        ->and($class->fresh()->status)->toBe(ClassStatus::Finished);

    $this->assertDatabaseHas('enrollments', [
        'student_id' => $student->id,
        'course_class_id' => $class->id,
        'status' => EnrollmentStatus::Finished->value,
    ]);
});

test('course finish blocks an unpaid current monthly installment without side effects', function () {
    $this->travelTo('2026-06-20 10:00:00');
    ['course' => $course, 'class' => $class] = courseFinishClass(['2026-06-10', '2026-07-10', '2026-08-10']);
    $student = Student::create(['name' => '月缴学员', 'parent_name' => '家长', 'parent_phone' => '13100003333']);
    courseFinishEnroll($class, $student);
    courseFinishMarkAttendance($student, $class, '2026-06-10');
    app(InstallmentService::class)->openPlan($student, $class, 100, $this->admin);

    actingAs($this->admin)
        ->post(route('admin.courses.finish.store', $course), ['confirm' => true])
        ->assertRedirect()
        ->assertSessionHas('toast', fn (array $toast): bool => $toast['type'] === 'error'
            && $toast['message'] === '有 1 项月缴未结清或计划缺期，请先处理');

    $this->assertDatabaseCount('payments', 0);
    $this->assertDatabaseCount('course_finish_reports', 0);
    $this->assertDatabaseHas('enrollments', [
        'student_id' => $student->id,
        'course_class_id' => $class->id,
        'status' => EnrollmentStatus::Active->value,
    ]);
    expect($course->fresh()->status)->toBe(CourseStatus::Active)
        ->and(PaymentInstallment::query()->where('status', InstallmentStatus::Pending->value)->count())->toBe(3)
        ->and(app(CreditLedgerService::class)->balanceFor($student->id, $course->id))->toBe(-1);
});

test('course finish accepts a paid current month without charging it again', function () {
    $this->travelTo('2026-06-20 10:00:00');
    ['course' => $course, 'class' => $class] = courseFinishClass(['2026-06-10', '2026-07-10', '2026-08-10']);
    $student = Student::create(['name' => '月缴学员', 'parent_name' => '家长', 'parent_phone' => '13100004444']);
    courseFinishEnroll($class, $student);
    courseFinishMarkAttendance($student, $class, '2026-06-10');
    app(InstallmentService::class)->openPlan($student, $class, 100, $this->admin);
    $current = PaymentInstallment::query()->whereDate('due_date', '2026-06-30')->firstOrFail();

    actingAs($this->admin)
        ->get(route('admin.billing.payments.create', [
            'student_id' => $student->id,
            'course_class_id' => $class->id,
            'billing_mode' => 'monthly_collect',
            'course_finish' => 1,
        ]))
        ->assertInertia(fn ($page) => $page
            ->where('courseFinish', true)
            ->has('openMonthlyInstallments', 1)
            ->where('openMonthlyInstallments.0.id', $current->id)
            ->where('openMonthlyInstallments.0.amount', 100)
        );

    actingAs($this->admin)
        ->post(route('admin.billing.payments.store'), [
            'billing_mode' => 'monthly_collect',
            'student_id' => $student->id,
            'course_class_id' => $class->id,
            'installment_id' => $current->id,
            'course_finish' => true,
            'payment_method' => 'cash',
            'payment_date' => now()->toDateString(),
            'amount' => 100,
            'lessons' => 1,
        ])
        ->assertRedirect(route('admin.courses.finish.show', $course))
        ->assertSessionHas('toast');

    actingAs($this->admin)
        ->post(route('admin.courses.finish.store', $course), ['confirm' => true])
        ->assertRedirect(route('admin.courses.show', $course))
        ->assertSessionHas('toast');

    $payment = Payment::query()->sole();
    $report = CourseFinishReport::query()->sole();

    expect((float) $payment->final_amount)->toBe(100.0)
        ->and($payment->billing_mode)->toBe(BillingMode::Monthly)
        ->and($current->fresh()->status)->toBe(InstallmentStatus::Paid)
        ->and((float) $report->final_monthly_amount)->toBe(0.0)
        ->and((float) $report->debt_settlement_amount)->toBe(0.0)
        ->and((float) $report->collected_amount)->toBe(0.0)
        ->and($report->canceled_installments)->toBe(2)
        ->and(app(CreditLedgerService::class)->balanceFor($student->id, $course->id))->toBe(0);
});

test('course finish allows a fully paid monthly plan with no open installments', function () {
    $this->travelTo('2026-06-20 10:00:00');
    ['course' => $course, 'class' => $class] = courseFinishClass(['2026-06-10']);
    $student = Student::create(['name' => '月缴学员', 'parent_name' => '家长', 'parent_phone' => '13100005555']);
    courseFinishEnroll($class, $student);
    courseFinishMarkAttendance($student, $class, '2026-06-10');
    app(InstallmentService::class)->openPlan($student, $class, 100, $this->admin);
    $current = PaymentInstallment::query()->sole();
    app(InstallmentService::class)->collect($current, [
        'payment_method' => 'cash',
        'payment_date' => now()->toDateString(),
    ], $this->admin, true);

    actingAs($this->admin)
        ->post(route('admin.courses.finish.store', $course), ['confirm' => true])
        ->assertRedirect(route('admin.courses.show', $course))
        ->assertSessionHas('toast');

    expect(Payment::query()->count())->toBe(1)
        ->and($current->fresh()->status)->toBe(InstallmentStatus::Paid)
        ->and(CourseFinishReport::query()->sole()->canceled_installments)->toBe(0);
});

test('historical debt from a dropped enrollment is reported without blocking or billing', function () {
    $this->travelTo('2026-06-20 10:00:00');
    ['course' => $course, 'class' => $class] = courseFinishClass(['2026-07-10']);
    $active = Student::create(['name' => '在读学员', 'parent_name' => '家长', 'parent_phone' => '13100006666']);
    $dropped = Student::create(['name' => '退班学员', 'parent_name' => '家长', 'parent_phone' => '13100007777']);
    courseFinishEnroll($class, $active);
    courseFinishEnroll($class, $dropped, 'dropped');

    StudentCourseCredit::query()->create([
        'student_id' => $dropped->id,
        'course_id' => $course->id,
        'lesson_credit' => -2,
    ]);

    actingAs($this->admin)
        ->post(route('admin.courses.finish.store', $course), ['confirm' => true])
        ->assertRedirect()
        ->assertSessionHas('toast');

    $report = CourseFinishReport::query()->sole();

    expect($course->fresh()->status)->toBe(CourseStatus::Finished)
        ->and($report->historical_debt_students)->toBe(1)
        ->and($report->historical_debt_lessons)->toBe(2)
        ->and((float) $report->historical_debt_amount)->toBe(200.0)
        ->and(Payment::query()->where('student_id', $dropped->id)->count())->toBe(0);
});

test('a finished course rejects repeat finishing and further business writes', function () {
    $this->travelTo('2026-06-20 10:00:00');
    ['course' => $course, 'class' => $class] = courseFinishClass(['2026-07-10']);
    $student = Student::create(['name' => '在读学员', 'parent_name' => '家长', 'parent_phone' => '13100008888']);
    courseFinishEnroll($class, $student);

    actingAs($this->admin)
        ->post(route('admin.courses.finish.store', $course), ['confirm' => true])
        ->assertSessionHas('toast');

    actingAs($this->admin)
        ->post(route('admin.courses.finish.store', $course), ['confirm' => true])
        ->assertSessionHas('toast', fn (array $toast): bool => $toast['type'] === 'error');

    actingAs($this->admin)
        ->post(route('admin.attendance.roll-call.store'), [
            'course_class_id' => $class->id,
            'class_date' => '2026-07-10',
            'attendances' => [$student->id => ['status' => 'present']],
        ])
        ->assertSessionHasErrors('course_class_id');

    actingAs($this->admin)
        ->post(route('admin.billing.payments.store'), [
            'student_id' => $student->id,
            'course_class_id' => $class->id,
            'billing_mode' => 'full',
            'package_lessons' => 1,
            'unit_price' => 100,
            'payment_method' => 'cash',
            'payment_date' => '2026-06-20',
        ])
        ->assertSessionHasErrors('course_class_id');

    expect(CourseFinishReport::query()->count())->toBe(1)
        ->and(Payment::query()->count())->toBe(0)
        ->and(AttendanceRecord::query()->count())->toBe(0);
});

test('finished course show exposes class list with teacher, time range and class dates', function () {
    $this->travelTo('2026-06-20 10:00:00');
    $teacher = Teacher::create(['name' => '陈老师', 'status' => 'active']);
    ['course' => $course, 'class' => $class] = courseFinishClass(['2026-06-10']);
    $class->update(['teacher_id' => $teacher->id]);
    $student = Student::create(['name' => '在读学员', 'parent_name' => '家长', 'parent_phone' => '13100009999']);
    courseFinishEnroll($class, $student);

    courseFinishMarkAttendance($student, $class, '2026-06-10');

    actingAs($this->admin)
        ->post(route('admin.courses.finish.store', $course), ['confirm' => true])
        ->assertRedirect(route('admin.courses.show', $course))
        ->assertSessionHas('toast');

    actingAs($this->admin)
        ->get(route('admin.courses.show', $course))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('catalog/Show')
            ->where('course.classes.0.teacher_name', '陈老师')
            ->where('course.classes.0.time_range', '09:00 - 10:30')
            ->where('course.classes.0.class_dates', ['2026-06-10'])
        );
});
