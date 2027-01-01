<?php

use App\Domain\Access\Data\UserRole;
use App\Domain\Billing\Data\LedgerType;
use App\Domain\Billing\Models\Payment;
use App\Domain\Billing\Models\StudentCreditLedger;
use App\Domain\Billing\Services\CreditLedgerService;
use App\Domain\Billing\Services\OpeningCreditService;
use App\Domain\Billing\Services\PaymentService;
use App\Domain\Catalog\Models\Course;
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
 * 老仓 OpeningCreditAsLessonsPaymentTest 场景基座移植：35 节 × ¥40、欠费报名、余额 -10。
 *
 * @return array{student: Student, class: CourseClass, course: Course}
 */
function openingCarrySetup(int $balance = -10): array
{
    $student = Student::create([
        'name' => '补录结转学员',
        'parent_name' => '家长',
        'parent_phone' => '13100002222',
    ]);

    $course = Course::create([
        'name' => '补录课程',
        'lesson_price' => 40,
        'total_lessons' => 35,
        'is_enrollable' => true,
    ]);

    // 课表已上完大部分（过去 40 天 35 节）
    $classDates = [];
    $cursor = Carbon::parse('2026-11-20');

    while (count($classDates) < 35) {
        $classDates[] = $cursor->toDateString();
        $cursor->addDay();
    }

    $class = CourseClass::create([
        'course_id' => $course->id,
        'name' => '补录结转班',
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
        'payment_status' => 'overdue',
        'enrolled_at' => '2026-11-20',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    if ($balance !== 0) {
        DB::table('student_course_credits')->insert([
            'student_id' => $student->id,
            'course_id' => $course->id,
            'lesson_credit' => $balance,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    return compact('student', 'class', 'course');
}

test('opening credit creates carry lessons payment and covers quote', function () {
    ['student' => $student, 'class' => $class, 'course' => $course] = openingCarrySetup(-10);

    actingAs($this->admin)
        ->post("/admin/billing/students/{$student->id}/opening-credit", [
            'mode' => 'lessons',
            'course_id' => $course->id,
            'lessons' => 3,
            'remark' => '暑假剩余',
            'payment_date' => '2026-12-30',
        ])->assertRedirect();

    // carry 单：lessons 模式 + 结转支付方式，3 × 40 = 120
    expect(DB::table('payments')->where([
        'student_id' => $student->id,
        'course_class_id' => $class->id,
        'billing_mode' => 'lessons',
        'payment_method' => 'carry',
        'lessons_purchased' => 3,
        'final_amount' => 120,
        'status' => 'paid',
    ])->exists())->toBeTrue();

    // purchase 流水（非 opening 流水）：复式唯一写入口
    expect(StudentCreditLedger::query()->where([
        'student_id' => $student->id,
        'type' => LedgerType::Purchase->value,
        'lessons_delta' => 3,
        'course_id' => $course->id,
    ])->exists())->toBeTrue()
        ->and(StudentCreditLedger::query()->where([
            'student_id' => $student->id,
            'type' => LedgerType::Opening->value,
            'lessons_delta' => 3,
        ])->exists())->toBeFalse();

    $credits = app(CreditLedgerService::class);
    expect($credits->balanceFor($student->id, $course->id))->toBe(-7)
        ->and($credits->alreadyCoveredLessons($student->id, $class->id))->toBe(3);

    // 老仓另有欠费名单页三口径断言（OverduePaymentService）与现金日报排除断言，
    // 分别随切片 7 欠费名单页 / 现金日报移植（cash daily carry 单列）。
});

test('opening credit without enrollment fails', function () {
    $student = Student::create([
        'name' => '无报名学员',
        'parent_name' => '家长',
        'parent_phone' => '13100003333',
    ]);
    $course = Course::create([
        'name' => '无报名课程',
        'lesson_price' => 40,
        'total_lessons' => 20,
        'is_enrollable' => true,
    ]);

    actingAs($this->admin)
        ->post("/admin/billing/students/{$student->id}/opening-credit", [
            'mode' => 'lessons',
            'course_id' => $course->id,
            'lessons' => 2,
            'remark' => '无报名',
        ])->assertRedirect()
        ->assertSessionHasErrors('course_id');

    expect(Payment::query()->where('student_id', $student->id)->count())->toBe(0);
});

test('opening credit amount mode uses entered final amount', function () {
    ['student' => $student, 'course' => $course] = openingCarrySetup(0);

    actingAs($this->admin)
        ->post("/admin/billing/students/{$student->id}/opening-credit", [
            'mode' => 'amount',
            'course_id' => $course->id,
            'amount' => 100,
            'unit_price' => 40,
            'remark' => '线下折算',
            'payment_date' => '2026-12-30',
        ])->assertRedirect();

    // 金额模式：100 ÷ 40 = 2 节，final 用录入金额 100
    expect(DB::table('payments')->where([
        'student_id' => $student->id,
        'payment_method' => 'carry',
        'lessons_purchased' => 2,
        'final_amount' => 100,
    ])->exists())->toBeTrue();

    expect(app(CreditLedgerService::class)->balanceFor($student->id, $course->id))->toBe(2);
});

test('opening credit amount mode with remainder appends remark', function () {
    ['student' => $student] = openingCarrySetup(0);
    $course = Course::create([
        'name' => '余数课程',
        'lesson_price' => 50,
        'total_lessons' => 20,
        'is_enrollable' => true,
    ]);

    $classDates = [];
    $cursor = Carbon::parse('2026-12-01');
    while (count($classDates) < 20) {
        $classDates[] = $cursor->toDateString();
        $cursor->addDay();
    }
    $class = CourseClass::create([
        'course_id' => $course->id,
        'name' => '余数班',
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
        'enrolled_at' => '2026-12-01',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    actingAs($this->admin)
        ->post("/admin/billing/students/{$student->id}/opening-credit", [
            'mode' => 'amount',
            'course_id' => $course->id,
            'amount' => 300,
            'unit_price' => 40,
            'remark' => '余数留痕',
            'payment_date' => '2026-12-30',
        ])->assertRedirect();

    // 300 ÷ 40 = 7 节，余数 20 元进备注
    $payment = Payment::query()->where('student_id', $student->id)->first();
    expect($payment->lessons_purchased)->toBe(7)
        ->and((float) $payment->final_amount)->toBe(300.0)
        ->and($payment->remark)->toContain('余数 20')
        ->and($payment->remark)->toContain('余数留痕');
});

/**
 * 结课场景基座：179 期镜像——课程 finished、报名 finished、余额负（欠费）。
 *
 * @return array{student: Student, class: CourseClass, course: Course}
 */
function openingFinishedSetup(int $balance = -31): array
{
    $setup = openingCarrySetup($balance);
    ['student' => $student, 'class' => $class, 'course' => $course] = $setup;

    $course->update(['status' => 'finished']);
    DB::table('enrollments')
        ->where('student_id', $student->id)
        ->where('course_class_id', $class->id)
        ->update(['status' => 'finished']);

    return $setup;
}

test('结课课程欠费学员可补录抵欠，挂在历史报名班级', function () {
    ['student' => $student, 'class' => $class, 'course' => $course] = openingFinishedSetup(-31);

    actingAs($this->admin)
        ->post("/admin/billing/students/{$student->id}/opening-credit", [
            'mode' => 'lessons',
            'course_id' => $course->id,
            'lessons' => 1,
            'remark' => '上期剩余1节',
            'payment_date' => '2027-01-01',
        ])->assertRedirect();

    expect(DB::table('payments')->where([
        'student_id' => $student->id,
        'course_class_id' => $class->id,
        'payment_method' => 'carry',
        'lessons_purchased' => 1,
        'final_amount' => 40,
        'status' => 'paid',
    ])->exists())->toBeTrue()
        ->and(app(CreditLedgerService::class)->balanceFor($student->id, $course->id))->toBe(-30);
});

test('结课课程补录超过欠费被拒', function () {
    ['student' => $student, 'course' => $course] = openingFinishedSetup(-31);

    actingAs($this->admin)
        ->post("/admin/billing/students/{$student->id}/opening-credit", [
            'mode' => 'lessons',
            'course_id' => $course->id,
            'lessons' => 32,
            'remark' => '上期剩余',
            'payment_date' => '2027-01-01',
        ])->assertInvalid(['lessons']);

    expect(app(CreditLedgerService::class)->balanceFor($student->id, $course->id))->toBe(-31);
});

test('结课课程无欠费学员不能补录', function () {
    ['student' => $student, 'course' => $course] = openingFinishedSetup(0);

    actingAs($this->admin)
        ->post("/admin/billing/students/{$student->id}/opening-credit", [
            'mode' => 'lessons',
            'course_id' => $course->id,
            'lessons' => 1,
            'remark' => '上期剩余',
            'payment_date' => '2027-01-01',
        ])->assertInvalid(['course']);
});

test('结课欠费学员补录遗留 + 实缴差额全链路归零', function () {
    ['student' => $student, 'class' => $class, 'course' => $course] = openingFinishedSetup(-31);

    // 补录上期遗留 1 节
    app(OpeningCreditService::class)
        ->storeByLessons($student, (int) $course->id, 1, '上期剩余1节', '2027-01-01', $this->admin);

    // 实缴差额 30 节（欠 31 节、上期遗留 1 节抵欠：31 - 1 = 30 × 40 = 1200，微信）
    app(PaymentService::class)->createPaidPayment([
        'student_id' => (int) $student->id,
        'course_class_id' => (int) $class->id,
        'package_lessons' => 30,
        'unit_price' => 40,
        'payment_method' => 'wechat',
        'payment_date' => '2027-01-01',
        'billing_mode' => 'lessons',
        'final_amount' => 1200,
        'remark' => '结课欠费结清',
        'transaction_no' => null,
        'discount_rule_id' => null,
    ], useLessonCredit: false, overrideAmount: true, actor: $this->admin);

    expect(app(CreditLedgerService::class)->balanceFor($student->id, $course->id))->toBe(0);

    // payment_status 归 paid（enum cast 列 value() 解包）
    $raw = DB::table('enrollments')
        ->where('student_id', $student->id)
        ->where('course_class_id', $class->id)
        ->value('payment_status');
    expect($raw)->toBe('paid');
});
