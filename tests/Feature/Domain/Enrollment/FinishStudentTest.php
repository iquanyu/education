<?php

use App\Domain\Access\Data\UserRole;
use App\Domain\Attendance\Models\AttendanceRecord;
use App\Domain\Billing\Data\LedgerType;
use App\Domain\Billing\Models\Payment;
use App\Domain\Billing\Models\StudentCourseCredit;
use App\Domain\Billing\Models\StudentCreditLedger;
use App\Domain\Billing\Services\CreditLedgerService;
use App\Domain\Billing\Services\Installments\InstallmentService;
use App\Domain\Catalog\Models\Course;
use App\Domain\Enrollment\Actions\FinishStudent;
use App\Domain\Enrollment\Data\EnrollmentStatus;
use App\Domain\Enrollment\Services\EnrollmentService;
use App\Domain\Finishing\Models\CourseFinishBalance;
use App\Domain\Finishing\Models\StudentFinishReport;
use App\Domain\Scheduling\Models\CourseClass;
use App\Domain\Student\Data\StudentTag;
use App\Domain\Student\Models\Student;
use App\Domain\Student\Query\StudentTagResolver;
use App\Models\User;
use Illuminate\Support\Facades\DB;

use function Pest\Laravel\actingAs;

beforeEach(function () {
    $this->admin = User::factory()->role(UserRole::Admin)->create();
    $this->travelTo('2026-06-20 10:00:00');
});

/**
 * 学员结课场景基座：一门课一个班，学员 active/paid 报名。
 *
 * @return array{student: Student, course: Course, class: CourseClass}
 */
function studentFinishScenario(int $lessons = 3, float $unitPrice = 100): array
{
    $course = Course::create([
        'name' => '学员结课课程',
        'lesson_price' => $unitPrice,
        'total_lessons' => $lessons,
        'total_price' => (string) ($lessons * $unitPrice),
        'is_enrollable' => true,
    ]);
    $class = CourseClass::create([
        'course_id' => $course->id,
        'name' => '学员结课班',
        'start_time' => '09:00:00',
        'end_time' => '10:30:00',
        'max_students' => 30,
        'class_dates' => ['2026-07-10'],
        'status' => 'active',
    ]);
    $student = Student::create(['name' => '结课学员', 'parent_name' => '家长', 'parent_phone' => '13100002001']);
    DB::table('enrollments')->insert([
        'course_class_id' => $class->id,
        'course_id' => $course->id,
        'student_id' => $student->id,
        'status' => 'active',
        'payment_status' => 'paid',
        'enrolled_at' => '2026-06-01',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    if ($lessons > 0) {
        $payment = Payment::query()->create([
            'student_id' => $student->id,
            'course_class_id' => $class->id,
            'course_id' => $course->id,
            'package_lessons' => $lessons,
            'lessons_purchased' => $lessons,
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
    }

    return ['student' => $student, 'course' => $course, 'class' => $class];
}

test('student finish preflight blocks on negative balance, unpaid monthly and duplicate course', function () {
    // 普通欠课：余额 -1
    ['student' => $student, 'course' => $course, 'class' => $class] = studentFinishScenario(0, 100);
    StudentCourseCredit::query()->create([
        'student_id' => $student->id,
        'course_id' => $course->id,
        'lesson_credit' => -1,
    ]);
    StudentCreditLedger::query()->create([
        'student_id' => $student->id,
        'type' => LedgerType::Consume->value,
        'lessons_delta' => -1,
        'course_id' => $course->id,
        'course_class_id' => $class->id,
        'remark' => '考勤扣次',
    ]);

    // 多班异常：同课程第二个班 active 报名
    $class2 = CourseClass::create([
        'course_id' => $course->id,
        'name' => '学员结课班2',
        'start_time' => '11:00:00',
        'end_time' => '12:30:00',
        'max_students' => 30,
        'class_dates' => ['2026-07-11'],
        'status' => 'active',
    ]);
    DB::table('enrollments')->insert([
        'course_class_id' => $class2->id,
        'course_id' => $course->id,
        'student_id' => $student->id,
        'status' => 'active',
        'payment_status' => 'paid',
        'enrolled_at' => '2026-06-01',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $preflight = app(FinishStudent::class)->preflight($student);
    $types = array_column($preflight['blockers'], 'type');

    expect($preflight['blocked'])->toBeTrue()
        ->and($types)->toContain('negative_balance')
        ->and($types)->toContain('duplicate_enrollments');
});

test('student finish settles all active enrollments, keeps balance and writes an immutable snapshot', function () {
    ['student' => $student, 'course' => $course] = studentFinishScenario(3, 100);

    actingAs($this->admin)
        ->post(route('admin.students.finish.store', $student), ['confirm' => true])
        ->assertRedirect(route('admin.students.index'))
        ->assertSessionHas('toast');

    $report = StudentFinishReport::query()->sole();

    expect($report->student_id)->toBe($student->id)
        ->and($report->finished_by)->toBe($this->admin->id)
        ->and(count($report->enrollments_snapshot))->toBe(1)
        ->and($report->enrollments_snapshot[0]['course_name'])->toBe('学员结课课程')
        ->and($report->balances_snapshot[0]['lessons'])->toBe(3)
        ->and($report->balances_snapshot[0]['cash_lessons'])->toBe(3)
        ->and($report->balances_snapshot[0]['noncash_lessons'])->toBe(0)
        // 余额保留：不生成结课余额台账，课次账不变
        ->and(CourseFinishBalance::query()->count())->toBe(0)
        ->and(app(CreditLedgerService::class)->balanceFor($student->id, $course->id))->toBe(3)
        ->and(app(StudentTagResolver::class)->resolve($student))->toBe(StudentTag::Left);

    $this->assertDatabaseHas('enrollments', [
        'student_id' => $student->id,
        'status' => EnrollmentStatus::Finished->value,
    ]);
});

test('student finish is idempotent and repeat finish writes no side effects', function () {
    ['student' => $student, 'course' => $course] = studentFinishScenario(1, 100);

    actingAs($this->admin)
        ->post(route('admin.students.finish.store', $student), ['confirm' => true])
        ->assertSessionHas('toast');

    $ledgerCount = StudentCreditLedger::query()->where('student_id', $student->id)->count();

    // 幂等成功返回（§2.6）：已有快照不重复写副作用
    $report = app(FinishStudent::class)->finish($student, $this->admin);

    expect(StudentFinishReport::query()->count())->toBe(1)
        ->and($report->id)->toBe(StudentFinishReport::query()->sole()->id)
        ->and(StudentCreditLedger::query()->where('student_id', $student->id)->count())->toBe($ledgerCount)
        ->and(app(CreditLedgerService::class)->balanceFor($student->id, $course->id))->toBe(1);
});

test('student finish show page renders preflight and already finished redirects', function () {
    ['student' => $student] = studentFinishScenario(1, 100);

    actingAs($this->admin)
        ->get(route('admin.students.finish.show', $student))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('student/Finish')
            ->where('student.name', '结课学员')
            ->has('preflight.blockers', 0)
        );

    actingAs($this->admin)
        ->post(route('admin.students.finish.store', $student), ['confirm' => true])
        ->assertSessionHas('toast');

    actingAs($this->admin)
        ->get(route('admin.students.finish.show', $student))
        ->assertRedirect(route('admin.students.index'));
});

test('teacher cannot finish a student', function () {
    ['student' => $student] = studentFinishScenario(1, 100);
    $teacher = User::factory()->role(UserRole::Teacher)->create();

    actingAs($teacher)
        ->post(route('admin.students.finish.store', $student), ['confirm' => true])
        ->assertForbidden();
});

test('resume via normal enrollment flips the tag back to enrolled', function () {
    ['student' => $student] = studentFinishScenario(1, 100);
    app(FinishStudent::class)->finish($student, $this->admin);

    expect(app(StudentTagResolver::class)->resolve($student))->toBe(StudentTag::Left);

    // 复课路径一：正常（待缴费）报名——老仓 assertClassAccepting 后 enroll
    $target = CourseClass::create([
        'course_id' => Course::create(['name' => '复课课程', 'lesson_price' => 100, 'total_lessons' => 5, 'is_enrollable' => true])->id,
        'name' => '复课班',
        'start_time' => '09:00:00',
        'end_time' => '10:30:00',
        'max_students' => 30,
        'class_dates' => ['2026-08-10'],
        'status' => 'active',
    ]);
    app(EnrollmentService::class)->enroll($target, [
        'student_id' => $student->id,
        'intent' => 'enroll',
    ]);

    expect(app(StudentTagResolver::class)->resolve($student))->toBe(StudentTag::Enrolled);
});

test('resume via trial enrollment flips the tag back to enrolled', function () {
    ['student' => $student] = studentFinishScenario(1, 100);
    app(FinishStudent::class)->finish($student, $this->admin);

    $target = CourseClass::create([
        'course_id' => Course::create(['name' => '试听复课课程', 'lesson_price' => 100, 'total_lessons' => 5, 'is_enrollable' => true])->id,
        'name' => '试听复课班',
        'start_time' => '09:00:00',
        'end_time' => '10:30:00',
        'max_students' => 30,
        'class_dates' => ['2026-08-10'],
        'status' => 'active',
    ]);
    app(EnrollmentService::class)->enroll($target, [
        'student_id' => $student->id,
        'intent' => 'trial',
        'trial_source' => 'walk_in',
    ]);

    expect(app(StudentTagResolver::class)->resolve($student))->toBe(StudentTag::Enrolled);
});

test('resume via finish balance transfer flips the tag back to enrolled', function () {
    ['student' => $student, 'course' => $course] = studentFinishScenario(3, 100);
    app(FinishStudent::class)->finish($student, $this->admin);

    // 原课程结课补录台账 → 转入新班（复课路径三）
    actingAs($this->admin)
        ->post(route('admin.courses.finish.store', $course), ['confirm' => true])
        ->assertSessionHas('toast');

    $balance = CourseFinishBalance::query()->sole();
    $target = CourseClass::create([
        'course_id' => Course::create(['name' => '余额转入复课课程', 'lesson_price' => 100, 'total_lessons' => 5, 'is_enrollable' => true])->id,
        'name' => '余额转入复课班',
        'start_time' => '09:00:00',
        'end_time' => '10:30:00',
        'max_students' => 30,
        'class_dates' => ['2026-08-10'],
        'status' => 'active',
    ]);

    actingAs($this->admin)
        ->post(route('admin.finish-balances.transfer', $balance), ['target_class_id' => $target->id])
        ->assertSessionHas('toast');

    expect(app(StudentTagResolver::class)->resolve($student))->toBe(StudentTag::Enrolled)
        ->and(app(CreditLedgerService::class)->balanceFor($student->id, $target->course_id))->toBe(3);
});

test('student finish blocks on pending makeup class', function () {
    ['student' => $student, 'course' => $course, 'class' => $class] = studentFinishScenario(1, 100);
    $makeupTarget = CourseClass::create([
        'course_id' => $course->id,
        'name' => '补课目标班',
        'start_time' => '13:00:00',
        'end_time' => '14:30:00',
        'max_students' => 30,
        'class_dates' => ['2026-06-18'],
        'status' => 'active',
    ]);

    DB::table('makeup_classes')->insert([
        'student_id' => $student->id,
        'original_class_id' => $class->id,
        'original_date' => '2026-06-10',
        'makeup_class_id' => $makeupTarget->id,
        'makeup_date' => '2026-06-18',
        'status' => 'pending',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $preflight = app(FinishStudent::class)->preflight($student);

    expect($preflight['blocked'])->toBeTrue()
        ->and(array_column($preflight['blockers'], 'type'))->toContain('pending_makeups');
});

test('student finish blocks on unpaid current monthly installment', function () {
    // 跨三个月班：6/7/8 月各一期月缴；6 月已到课未缴 → 当月未清阻断
    ['student' => $student, 'course' => $course, 'class' => $class] = studentFinishScenario(0, 100);
    $class->forceFill(['class_dates' => ['2026-06-10', '2026-07-10', '2026-08-10']])->save();
    AttendanceRecord::query()->create([
        'student_id' => $student->id,
        'course_class_id' => $class->id,
        'class_date' => '2026-06-10',
        'status' => 'present',
    ]);
    app(InstallmentService::class)->openPlan($student, $class, 100, $this->admin);

    $preflight = app(FinishStudent::class)->preflight($student);

    expect($preflight['blocked'])->toBeTrue()
        ->and(array_column($preflight['blockers'], 'type'))->toContain('monthly_unpaid');

    actingAs($this->admin)
        ->post(route('admin.students.finish.store', $student), ['confirm' => true])
        ->assertSessionHas('toast', fn (array $toast): bool => $toast['type'] === 'error');

    expect(StudentFinishReport::query()->count())->toBe(0);
});
