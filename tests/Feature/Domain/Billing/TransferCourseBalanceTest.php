<?php

use App\Domain\Access\Data\UserRole;
use App\Domain\Billing\Data\LedgerType;
use App\Domain\Billing\Models\Payment;
use App\Domain\Billing\Models\StudentCourseCredit;
use App\Domain\Billing\Models\StudentCreditLedger;
use App\Domain\Billing\Services\CreditLedgerService;
use App\Domain\Catalog\Models\Course;
use App\Domain\Enrollment\Data\EnrollmentStatus;
use App\Domain\Enrollment\Models\Enrollment;
use App\Domain\Scheduling\Models\CourseClass;
use App\Domain\Student\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->admin = User::factory()->role(UserRole::Admin)->create();
    $this->credits = app(CreditLedgerService::class);
});

/**
 * 转班基座：两门课各一班 + 学员在源班在读。
 *
 * @return array{student: Student, fromCourse: Course, toCourse: Course, fromClass: CourseClass, toClass: CourseClass}
 */
function transferSetup(): array
{
    $fromCourse = Course::create([
        'name' => '转出课程',
        'lesson_price' => 100,
        'total_lessons' => 20,
        'is_enrollable' => true,
    ]);
    $toCourse = Course::create([
        'name' => '转入课程',
        'lesson_price' => 120,
        'total_lessons' => 20,
        'is_enrollable' => true,
    ]);

    $fromClass = CourseClass::create([
        'course_id' => $fromCourse->id,
        'name' => '转出班',
        'start_time' => '09:00',
        'end_time' => '10:30',
        'max_students' => 10,
        'class_dates' => ['2027-01-02'],
        'status' => 'active',
    ]);
    $toClass = CourseClass::create([
        'course_id' => $toCourse->id,
        'name' => '转入班',
        'start_time' => '16:00',
        'end_time' => '17:30',
        'max_students' => 10,
        'class_dates' => ['2027-01-03'],
        'status' => 'active',
    ]);

    $student = Student::create([
        'name' => '转班学员',
        'parent_name' => '家长',
        'parent_phone' => '13100005555',
    ]);

    // 只建源班在读（目标班由 transfer upsert 生成；预建会触发跨课程唯一 active 守卫）
    Enrollment::create([
        'course_class_id' => $fromClass->id,
        'course_id' => $fromClass->course_id,
        'student_id' => $student->id,
        'status' => EnrollmentStatus::Active,
        'enrolled_at' => '2026-12-01',
        'payment_status' => 'paid',
    ]);

    return compact('student', 'fromCourse', 'toCourse', 'fromClass', 'toClass');
}

/**
 * 记一笔现金来源 purchase（已实收缴费单）。
 */
function seedCashPurchase(
    Student $student,
    Course $course,
    CourseClass $class,
    int $lessons,
    float $finalAmount,
    int $alreadyConsumed = 0,
): Payment {
    $payment = Payment::create([
        'student_id' => $student->id,
        'course_class_id' => $class->id,
        'course_id' => $course->id,
        'package_lessons' => $lessons,
        'lessons_purchased' => $lessons,
        'unit_price' => $finalAmount / $lessons,
        'original_amount' => $finalAmount,
        'final_amount' => $finalAmount,
        'payment_method' => 'wechat',
        'payment_date' => '2026-10-01',
        'status' => 'paid',
        'billing_mode' => 'lessons',
    ]);

    StudentCreditLedger::create([
        'student_id' => $student->id,
        'course_id' => $course->id,
        'course_class_id' => $class->id,
        'payment_id' => $payment->id,
        'type' => LedgerType::Purchase->value,
        'lessons_delta' => $lessons - $alreadyConsumed,
        'remark' => '购课',
    ]);

    StudentCourseCredit::create([
        'student_id' => $student->id,
        'course_id' => $course->id,
        'lesson_credit' => $lessons - $alreadyConsumed,
    ]);

    return $payment;
}

test('跨课程转班：正余额按 lot 逐笔结转，现金来源保留', function () {
    ['student' => $student, 'fromCourse' => $fromCourse, 'toCourse' => $toCourse, 'fromClass' => $fromClass, 'toClass' => $toClass] = transferSetup();

    $payment = seedCashPurchase($student, $fromCourse, $fromClass, 10, 1000);

    $moved = $this->credits->transferCourseBalance(
        $student, $fromCourse->id, $toCourse->id, $fromClass->id, $toClass->id, $this->admin->id,
    );

    expect($moved)->toBe(10)
        ->and($this->credits->balanceFor($student->id, $fromCourse->id))->toBe(0)
        ->and($this->credits->balanceFor($student->id, $toCourse->id))->toBe(10);

    // 现金 lot 保留：转入侧 carry 流水带 payment_id，转入课程可退现金
    $carryIn = StudentCreditLedger::query()
        ->where('student_id', $student->id)
        ->where('course_id', $toCourse->id)
        ->where('type', LedgerType::Carry->value)
        ->first();
    expect($carryIn)->not->toBeNull()
        ->and($carryIn->payment_id)->toBe($payment->id)
        ->and($carryIn->source_ledger_id)->not->toBeNull();

    $quote = $this->credits->refundQuote($payment->fresh());
    // 转入课程持有 10 节现金来源 → 退费口径仍可见该 lot
    expect($this->credits->remainingCreditLots($student->fresh(), $toCourse->id))
        ->toHaveCount(1)
        ->and($this->credits->remainingCreditLots($student->fresh(), $toCourse->id)[0]['payment_id'])->toBe($payment->id);
});

test('跨课程转班：负余额整体结转为欠课', function () {
    ['student' => $student, 'fromCourse' => $fromCourse, 'toCourse' => $toCourse, 'fromClass' => $fromClass, 'toClass' => $toClass] = transferSetup();

    StudentCourseCredit::create([
        'student_id' => $student->id,
        'course_id' => $fromCourse->id,
        'lesson_credit' => -3,
    ]);
    StudentCreditLedger::create([
        'student_id' => $student->id,
        'course_id' => $fromCourse->id,
        'course_class_id' => $fromClass->id,
        'type' => LedgerType::Consume->value,
        'lessons_delta' => -3,
        'remark' => '欠课',
    ]);

    $moved = $this->credits->transferCourseBalance(
        $student, $fromCourse->id, $toCourse->id, $fromClass->id, $toClass->id, $this->admin->id,
    );

    expect($moved)->toBe(-3)
        ->and($this->credits->balanceFor($student->id, $fromCourse->id))->toBe(0)
        ->and($this->credits->balanceFor($student->id, $toCourse->id))->toBe(-3);

    // 负余额无现金来源：转入侧行为 adjust、不带 payment_id
    $in = StudentCreditLedger::query()
        ->where('student_id', $student->id)
        ->where('course_id', $toCourse->id)
        ->first();
    expect($in->type->value)->toBe(LedgerType::Adjust->value)
        ->and($in->payment_id)->toBeNull();
});

test('跨课程转班：无流水来源的余额按非现金整体结转', function () {
    ['student' => $student, 'fromCourse' => $fromCourse, 'toCourse' => $toCourse] = transferSetup();

    // 直接写余额（历史数据形态），无对应流水
    StudentCourseCredit::query()
        ->where('student_id', $student->id)
        ->where('course_id', $fromCourse->id)
        ->delete();
    StudentCourseCredit::create([
        'student_id' => $student->id,
        'course_id' => $fromCourse->id,
        'lesson_credit' => 4,
    ]);

    $moved = $this->credits->transferCourseBalance(
        $student, $fromCourse->id, $toCourse->id, null, null, $this->admin->id,
    );

    expect($moved)->toBe(4)
        ->and($this->credits->balanceFor($student->id, $fromCourse->id))->toBe(0)
        ->and($this->credits->balanceFor($student->id, $toCourse->id))->toBe(4);

    // 不凭空产生现金口径：转入侧无 payment_id
    $in = StudentCreditLedger::query()
        ->where('student_id', $student->id)
        ->where('course_id', $toCourse->id)
        ->first();
    expect($in->type->value)->toBe(LedgerType::Adjust->value)
        ->and($in->payment_id)->toBeNull();
});

test('transferCourseBalance 守卫：同课程拒绝', function () {
    ['student' => $student, 'fromCourse' => $fromCourse] = transferSetup();

    $this->credits->transferCourseBalance($student, $fromCourse->id, $fromCourse->id);
})->throws(InvalidArgumentException::class);

test('transferCourseBalance 守卫：零余额返回 0 不写流水', function () {
    ['student' => $student, 'fromCourse' => $fromCourse, 'toCourse' => $toCourse] = transferSetup();

    StudentCourseCredit::query()
        ->where('student_id', $student->id)
        ->where('course_id', $fromCourse->id)
        ->delete();

    $moved = $this->credits->transferCourseBalance(
        $student, $fromCourse->id, $toCourse->id, null, null, $this->admin->id,
    );

    expect($moved)->toBe(0)
        ->and(StudentCreditLedger::query()
            ->where('student_id', $student->id)
            ->where('course_id', $toCourse->id)
            ->exists())->toBeFalse();
});

test('转班端点：跨课程余额迁移 + lessons_moved 留痕', function () {
    ['student' => $student, 'fromCourse' => $fromCourse, 'toCourse' => $toCourse, 'fromClass' => $fromClass, 'toClass' => $toClass] = transferSetup();

    seedCashPurchase($student, $fromCourse, $fromClass, 5, 500);

    actingAs($this->admin)
        ->post('/admin/enrollments/transfer', [
            'student_id' => $student->id,
            'from_class_id' => $fromClass->id,
            'to_class_id' => $toClass->id,
            'effective_on' => '2027-01-05',
            'note' => '水平提升',
        ])
        ->assertRedirect()
        ->assertSessionDoesntHaveErrors();

    expect($this->credits->balanceFor($student->id, $fromCourse->id))->toBe(0)
        ->and($this->credits->balanceFor($student->id, $toCourse->id))->toBe(5);

    $this->assertDatabaseHas('class_transfers', [
        'student_id' => $student->id,
        'from_course_id' => $fromCourse->id,
        'to_course_id' => $toCourse->id,
        'lessons_moved' => 5,
    ]);
});

test('转班端点：同课程余额不动 + lessons_moved=0', function () {
    ['student' => $student, 'fromCourse' => $fromCourse, 'fromClass' => $fromClass] = transferSetup();

    $sameCourseClass = CourseClass::create([
        'course_id' => $fromCourse->id,
        'name' => '同课另一班',
        'start_time' => '14:00',
        'end_time' => '15:30',
        'max_students' => 10,
        'class_dates' => ['2027-01-04'],
        'status' => 'active',
    ]);

    seedCashPurchase($student, $fromCourse, $fromClass, 6, 600);

    actingAs($this->admin)
        ->post('/admin/enrollments/transfer', [
            'student_id' => $student->id,
            'from_class_id' => $fromClass->id,
            'to_class_id' => $sameCourseClass->id,
            'effective_on' => '2027-01-05',
        ])
        ->assertRedirect()
        ->assertSessionDoesntHaveErrors();

    expect($this->credits->balanceFor($student->id, $fromCourse->id))->toBe(6);

    $this->assertDatabaseHas('class_transfers', [
        'student_id' => $student->id,
        'lessons_moved' => 0,
    ]);
});

test('转班预览端点：跨课程返回将结转余额', function () {
    ['student' => $student, 'fromCourse' => $fromCourse, 'toCourse' => $toCourse, 'fromClass' => $fromClass, 'toClass' => $toClass] = transferSetup();

    seedCashPurchase($student, $fromCourse, $fromClass, 7, 700);

    actingAs($this->admin)
        ->get('/admin/enrollments/transfer-preview?'.http_build_query([
            'student_id' => $student->id,
            'from_class_id' => $fromClass->id,
            'to_class_id' => $toClass->id,
        ]))
        ->assertOk()
        ->assertJsonPath('same_course', false)
        ->assertJsonPath('lessons_to_move', 7)
        ->assertJsonPath('to_class.course_name', '转入课程');
});

test('转班预览端点：同课程 lessons_to_move=0', function () {
    ['student' => $student, 'fromCourse' => $fromCourse, 'fromClass' => $fromClass] = transferSetup();

    $sameCourseClass = CourseClass::create([
        'course_id' => $fromCourse->id,
        'name' => '同课另一班',
        'start_time' => '14:00',
        'end_time' => '15:30',
        'max_students' => 10,
        'class_dates' => ['2027-01-04'],
        'status' => 'active',
    ]);

    actingAs($this->admin)
        ->get('/admin/enrollments/transfer-preview?'.http_build_query([
            'student_id' => $student->id,
            'from_class_id' => $fromClass->id,
            'to_class_id' => $sameCourseClass->id,
        ]))
        ->assertOk()
        ->assertJsonPath('same_course', true)
        ->assertJsonPath('lessons_to_move', 0);
});
