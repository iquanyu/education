<?php

use App\Domain\Access\Data\UserRole;
use App\Domain\Billing\Data\LedgerType;
use App\Domain\Billing\Data\PaymentMethod;
use App\Domain\Billing\Data\PaymentStatus;
use App\Domain\Billing\Models\Payment;
use App\Domain\Billing\Models\StudentCourseCredit;
use App\Domain\Billing\Models\StudentCreditLedger;
use App\Domain\Billing\Services\CreditLedgerService;
use App\Domain\Billing\Services\QuotingService;
use App\Domain\Catalog\Models\Course;
use App\Domain\Scheduling\Models\CourseClass;
use App\Domain\Student\Models\Student;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->admin = User::factory()->role(UserRole::Admin)->create();
});

/**
 * 老仓 AnchorQuoteTest 场景基座移植：35 节 × ¥40，逐日课表，D=锚点日。
 *
 * @return array{student: Student, course: Course, class: CourseClass, dates: list<string>}
 */
function anchorQuoteSetup(string $enrolledAt = '2026-09-01', int $totalLessons = 35): array
{
    $student = Student::create([
        'name' => '锚点报价学员',
        'parent_name' => '家长',
        'parent_phone' => '13100001111',
    ]);

    $course = Course::create([
        'name' => '锚点报价课程',
        'lesson_price' => 40,
        'total_lessons' => $totalLessons,
        'is_enrollable' => true,
    ]);

    $dates = [];
    $cursor = Carbon::parse($enrolledAt);

    while (count($dates) < $totalLessons) {
        $dates[] = $cursor->toDateString();
        $cursor->addDay();
    }

    $class = CourseClass::create([
        'course_id' => $course->id,
        'name' => '锚点报价班',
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
        'enrolled_at' => $enrolledAt,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    return compact('student', 'course', 'class') + ['dates' => $dates];
}

test('anchor quote on enroll day with no attendance charges full future package', function () {
    ['student' => $student, 'class' => $class] = anchorQuoteSetup();

    $quote = app(QuotingService::class)->anchorQuote($student, $class, '2026-09-01', 40);

    expect($quote['past_attended'])->toBe(0)
        ->and($quote['leave_before'])->toBe(0)
        ->and($quote['unmarked_past'])->toBe(0)
        ->and($quote['future_sched'])->toBe(35)
        ->and($quote['billable_lessons'])->toBe(35)
        ->and($quote['original_amount'])->toBe(1400.0);
});

test('anchor quote excludes leave before D and counts present', function () {
    ['student' => $student, 'class' => $class, 'dates' => $dates] = anchorQuoteSetup();

    // 9/1–9/10: 5 present + 5 leave; D=9/11 → past_attended=5, leave=5, future=25
    // 直写 DB，避免 SQLite + date cast 时区把日期挪一天
    foreach (array_slice($dates, 0, 5) as $day) {
        DB::table('attendance_records')->insert([
            'student_id' => $student->id,
            'course_class_id' => $class->id,
            'class_date' => $day,
            'status' => 'present',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    foreach (array_slice($dates, 5, 5) as $day) {
        DB::table('attendance_records')->insert([
            'student_id' => $student->id,
            'course_class_id' => $class->id,
            'class_date' => $day,
            'status' => 'leave',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    $quote = app(QuotingService::class)->anchorQuote($student, $class, '2026-09-11', 40);

    expect($quote['past_attended'])->toBe(5)
        ->and($quote['leave_before'])->toBe(5)
        ->and($quote['unmarked_past'])->toBe(0)
        ->and($quote['future_sched'])->toBe(25)
        ->and($quote['billable_lessons'])->toBe(30)
        ->and($quote['original_amount'])->toBe(1200.0);
});

test('unmarked past before anchor counts as future prepaid', function () {
    ['student' => $student, 'class' => $class, 'dates' => $dates] = anchorQuoteSetup();

    DB::table('attendance_records')->insert([
        'student_id' => $student->id,
        'course_class_id' => $class->id,
        'class_date' => $dates[0],
        'status' => 'present',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $quote = app(QuotingService::class)->anchorQuote($student, $class, '2026-09-05', 40);

    // 9/1 present; 9/2–9/4 unmarked → future prepaid; 9/5–end future
    expect($quote['past_attended'])->toBe(1)
        ->and($quote['unmarked_past'])->toBe(3)
        ->and($quote['future_sched'])->toBe(31)
        ->and($quote['billable_lessons'])->toBe(35);
});

test('positive credit and already covered reduce billable', function () {
    ['student' => $student, 'course' => $course, 'class' => $class] = anchorQuoteSetup();

    StudentCourseCredit::query()->create([
        'student_id' => $student->id,
        'course_id' => $course->id,
        'lesson_credit' => 4,
    ]);

    Payment::query()->create([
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
        'payment_method' => PaymentMethod::Cash->value,
        'payment_date' => '2026-09-01',
        'status' => PaymentStatus::Paid->value,
        'billing_mode' => 'full',
    ]);

    $quote = app(QuotingService::class)->anchorQuote($student, $class, '2026-09-01', 40);

    // gross 35 − credit 4 − covered 10 = 21
    expect($quote['credit_pos'])->toBe(4)
        ->and($quote['already_covered'])->toBe(10)
        ->and($quote['billable_lessons'])->toBe(21)
        ->and($quote['original_amount'])->toBe(840.0);
});

test('late enroll skips dates before enrolled_at like xiao hong', function () {
    ['student' => $student, 'course' => $course] = [
        'student' => Student::create(['name' => '小红', 'parent_name' => '家长', 'parent_phone' => '13100002222']),
        'course' => Course::create(['name' => '小红的课程', 'lesson_price' => 40, 'total_lessons' => 35, 'is_enrollable' => true]),
    ];

    $allDates = [];
    $cursor = Carbon::parse('2026-09-01');

    while (count($allDates) < 35) {
        $allDates[] = $cursor->toDateString();
        $cursor->addDay();
    }

    $class = CourseClass::create([
        'course_id' => $course->id,
        'name' => '小红的班',
        'start_time' => '09:00',
        'end_time' => '10:30',
        'max_students' => 30,
        'class_dates' => $allDates,
        'status' => 'active',
    ]);

    // 开课后第 6 天来（跳过前 6 节）
    DB::table('enrollments')->insert([
        'course_class_id' => $class->id,
        'course_id' => $course->id,
        'student_id' => $student->id,
        'status' => 'active',
        'payment_status' => 'pending_payment',
        'enrolled_at' => '2026-09-07',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $quote = app(QuotingService::class)->anchorQuote($student, $class, '2026-09-07', 40);

    expect($quote['package_lessons'])->toBe(29)
        ->and($quote['billable_lessons'])->toBe(29)
        ->and($quote['original_amount'])->toBe(1160.0);
});

test('negative credit does not inflate anchorQuote billable lessons', function () {
    // 老仓 LessonPackageBillingTest 同名用例移植：负余额不放大应收
    ['student' => $student, 'course' => $course, 'class' => $class] = anchorQuoteSetup();

    StudentCourseCredit::query()->create([
        'student_id' => $student->id,
        'course_id' => $course->id,
        'lesson_credit' => -3,
    ]);

    $quote = app(QuotingService::class)->anchorQuote($student, $class, '2026-09-01', 40);

    expect($quote['credit_pos'])->toBe(0)
        ->and($quote['billable_lessons'])->toBe(35)
        ->and($quote['original_amount'])->toBe(1400.0);
});

test('复式不变量：applyDelta 后余额恒等于流水汇总', function () {
    ['student' => $student, 'course' => $course, 'class' => $class] = anchorQuoteSetup();

    $credits = app(CreditLedgerService::class);

    $credits->applyDelta($student, LedgerType::Opening, 5, $course->id, [
        'remark' => '补录', 'courseClassId' => $class->id, 'createdBy' => $this->admin->id,
    ]);
    $credits->applyDelta($student, LedgerType::Consume, -2, $course->id, [
        'allowNegative' => true, 'courseClassId' => $class->id,
    ]);
    $credits->applyDelta($student, LedgerType::Adjust, 1, $course->id, ['remark' => '冲正']);

    $balance = $credits->balanceFor($student->id, $course->id);
    $ledgerSum = (int) StudentCreditLedger::query()
        ->where('student_id', $student->id)
        ->where('course_id', $course->id)
        ->sum('lessons_delta');

    expect($balance)->toBe(4)
        ->and($ledgerSum)->toBe(4)
        ->and($balance)->toBe($ledgerSum);
});

test('applyDelta 守卫：负向穿负未 allowNegative 拒绝且零副作用', function () {
    ['student' => $student, 'course' => $course] = anchorQuoteSetup();

    $credits = app(CreditLedgerService::class);
    $credits->applyDelta($student, LedgerType::Opening, 2, $course->id, []);

    expect(fn () => $credits->applyDelta(
        $student,
        LedgerType::Consume,
        -3,
        $course->id,
        [],
    ))->toThrow(InvalidArgumentException::class);

    // 余额与流水未变（事务回滚）
    expect($credits->balanceFor($student->id, $course->id))->toBe(2)
        ->and(StudentCreditLedger::query()->count())->toBe(1);
});
