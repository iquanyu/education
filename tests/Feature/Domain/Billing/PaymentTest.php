<?php

use App\Domain\Access\Data\UserRole;
use App\Domain\Billing\Data\LedgerType;
use App\Domain\Billing\Models\DiscountRule;
use App\Domain\Billing\Models\Payment;
use App\Domain\Billing\Models\StudentCourseCredit;
use App\Domain\Billing\Models\StudentCreditLedger;
use App\Domain\Billing\Models\StudentDiscount;
use App\Domain\Billing\Services\CreditLedgerService;
use App\Domain\Catalog\Models\Course;
use App\Domain\Scheduling\Models\CourseClass;
use App\Domain\Student\Models\Student;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->admin = User::factory()->role(UserRole::Admin)->create();
});

/**
 * 老仓 LessonPackageBillingTest 场景基座移植：20 节 × ¥50。
 *
 * @return array{student: Student, course: Course, class: CourseClass}
 */
function lessonBillingSetup(int $lessonCredit = 0): array
{
    $student = Student::create([
        'name' => '课次账单学员',
        'parent_name' => '家长',
        'parent_phone' => '13100001111',
    ]);

    $totalLessons = 20;
    $course = Course::create([
        'name' => '课次账单课程',
        'lesson_price' => 50,
        'total_lessons' => $totalLessons,
        'is_enrollable' => true,
    ]);

    $enrolledAt = '2026-09-01';
    $classDates = [];
    $cursor = Carbon::parse($enrolledAt);

    while (count($classDates) < $totalLessons) {
        $classDates[] = $cursor->toDateString();
        $cursor->addDay();
    }

    $class = CourseClass::create([
        'course_id' => $course->id,
        'name' => '课次账单班',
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
        'enrolled_at' => $enrolledAt,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    if ($lessonCredit !== 0) {
        seedCourseCredit($student, $course->id, $lessonCredit);
    }

    return compact('student', 'course', 'class');
}

function seedCourseCredit(Student $student, int $courseId, int $lessonCredit): void
{
    StudentCourseCredit::query()->updateOrCreate(
        ['student_id' => $student->id, 'course_id' => $courseId],
        ['lesson_credit' => $lessonCredit],
    );
}

/**
 * @param  array<string, mixed>  $overrides
 */
function storePayment(Student $student, CourseClass $class, array $overrides = []): TestResponse
{
    return actingAs(test()->admin)->post('/admin/billing/payments', array_merge([
        'student_id' => $student->id,
        'course_class_id' => $class->id,
        'billing_mode' => 'full',
        'package_lessons' => 20,
        'unit_price' => 50,
        'payment_method' => 'cash',
        'payment_date' => '2026-09-01',
    ], $overrides));
}

test('new purchase without credit charges full package and adds lessons', function () {
    ['student' => $student, 'class' => $class] = lessonBillingSetup();

    storePayment($student, $class)->assertRedirect();

    expect(DB::table('payments')->where([
        'student_id' => $student->id,
        'package_lessons' => 20,
        'lessons_purchased' => 20,
        'lessons_credited' => 0,
        'final_amount' => 1000,
        'status' => 'paid',
    ])->exists())->toBeTrue();

    $credits = app(CreditLedgerService::class);
    expect($credits->balanceFor($student->id, $class->course_id))->toBe(20);

    expect(StudentCreditLedger::query()->where([
        'student_id' => $student->id,
        'type' => LedgerType::Purchase->value,
        'lessons_delta' => 20,
    ])->exists())->toBeTrue();

    // 报名置 paid
    expect(DB::table('enrollments')->where('student_id', $student->id)->value('payment_status'))->toBe('paid');
});

test('existing lesson credit offsets billable lessons on payment', function () {
    ['student' => $student, 'class' => $class] = lessonBillingSetup(3);

    storePayment($student, $class, [
        'use_lesson_credit' => true,
        'payment_method' => 'wechat',
    ])->assertRedirect();

    expect(DB::table('payments')->where([
        'student_id' => $student->id,
        'lessons_purchased' => 17,
        'lessons_credited' => 3,
        'final_amount' => 850,
    ])->exists())->toBeTrue();

    expect(app(CreditLedgerService::class)->balanceFor($student->id, $class->course_id))->toBe(20);
});

test('credit carries across class change for renewal quote', function () {
    ['student' => $student, 'course' => $course] = lessonBillingSetup(8);

    $dates = [];
    $cursor = Carbon::parse('2026-09-01');

    while (count($dates) < 20) {
        $dates[] = $cursor->toDateString();
        $cursor->addDay();
    }

    $classB = CourseClass::create([
        'course_id' => $course->id,
        'name' => '换班目标班',
        'start_time' => '09:00',
        'end_time' => '10:30',
        'max_students' => 30,
        'class_dates' => $dates,
        'status' => 'active',
    ]);

    DB::table('enrollments')->insert([
        'course_class_id' => $classB->id,
        'course_id' => $course->id,
        'student_id' => $student->id,
        'status' => 'active',
        'payment_status' => 'pending_payment',
        'enrolled_at' => '2026-09-01',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    storePayment($student, $classB)->assertRedirect();

    expect(DB::table('payments')->where([
        'student_id' => $student->id,
        'course_class_id' => $classB->id,
        'lessons_purchased' => 12,
        'final_amount' => 600,
    ])->exists())->toBeTrue();

    expect(app(CreditLedgerService::class)->balanceFor($student->id, $course->id))->toBe(20);
});

test('lessons mode stores exact N without anchor cap', function () {
    // 老仓 LessonsBillingModeTest 移植
    ['student' => $student, 'class' => $class] = lessonBillingSetup();

    storePayment($student, $class, [
        'billing_mode' => 'lessons',
        'package_lessons' => 20,
    ])->assertRedirect();

    $payment = Payment::query()->where('student_id', $student->id)->first();
    expect($payment->billing_mode->value)->toBe('lessons')
        ->and((float) $payment->original_amount)->toBe(1000.0)
        ->and((float) $payment->final_amount)->toBe(1000.0)
        ->and($payment->lessons_purchased)->toBe(20)
        ->and(app(CreditLedgerService::class)->balanceFor($student->id, $class->course_id))->toBe(20);
});

test('payment create discounts use the quoted amount not the full package', function () {
    // 正余额 10 → 锚点应收 500；九折打在应收上而非整包 1000
    ['student' => $student, 'course' => $course, 'class' => $class] = lessonBillingSetup(10);

    $rule = DiscountRule::create([
        'name' => '九折',
        'discount_type' => 'percent',
        'discount_value' => 90,
        'tax_base' => 'receivable',
        'scope' => 'global',
        'is_active' => true,
    ]);

    storePayment($student, $class, ['discount_rule_id' => $rule->id])->assertRedirect();

    $payment = Payment::query()->where('student_id', $student->id)->first();
    expect($payment->lessons_purchased)->toBe(10)
        ->and((float) $payment->original_amount)->toBe(500.0)
        ->and((float) $payment->discount_amount)->toBe(50.0)
        ->and((float) $payment->final_amount)->toBe(450.0);
});

test('list price tax base discounts the full package regardless of receivable', function () {
    // 余额 10 时应收 500，但挂牌税基九折 = 1000 × 10% = 100 减免
    ['student' => $student, 'class' => $class] = lessonBillingSetup(10);

    $rule = DiscountRule::create([
        'name' => '整包九折',
        'discount_type' => 'percent',
        'discount_value' => 90,
        'tax_base' => 'list_price',
        'scope' => 'global',
        'is_active' => true,
    ]);

    storePayment($student, $class, ['discount_rule_id' => $rule->id])->assertRedirect();

    $payment = Payment::query()->where('student_id', $student->id)->first();
    // 挂牌基数 1000 上九折：减 100；original 随税基 1000，final = 900
    expect((float) $payment->discount_amount)->toBe(100.0)
        ->and((float) $payment->original_amount)->toBe(1000.0)
        ->and((float) $payment->final_amount)->toBe(900.0);
});

test('student personal discount overrides public rule', function () {
    ['student' => $student, 'class' => $class] = lessonBillingSetup();

    DiscountRule::create([
        'name' => '公共九折',
        'discount_type' => 'percent',
        'discount_value' => 90,
        'scope' => 'global',
        'is_active' => true,
    ]);

    StudentDiscount::create([
        'student_id' => $student->id,
        'course_class_id' => null,
        'discount_type' => 'fixed',
        'discount_value' => 200,
        'discount_note' => '老学员减免',
        'is_active' => true,
    ]);

    storePayment($student, $class, [
        'discount_rule_id' => DiscountRule::query()->first()->id,
    ])->assertRedirect();

    $payment = Payment::query()->where('student_id', $student->id)->first();
    // 个人固定减免 200 压倒公共规则，且 remark 留痕
    expect((float) $payment->final_amount)->toBe(800.0)
        ->and($payment->discount_rule_id)->toBeNull()
        ->and($payment->remark)->toContain('老学员减免');
});

test('custom final amount stores override', function () {
    ['student' => $student, 'class' => $class] = lessonBillingSetup();

    storePayment($student, $class, [
        'override_amount' => true,
        'final_amount' => 800,
        'remark' => '议价',
    ])->assertRedirect();

    $payment = Payment::query()->where('student_id', $student->id)->first();
    expect((float) $payment->final_amount)->toBe(800.0)
        ->and($payment->lessons_purchased)->toBe(20)
        ->and($payment->remark)->toBe('议价');
});

test('billable zero without override rejected', function () {
    // 余额已覆盖锚点应收 → 拒绝空缴
    ['student' => $student, 'class' => $class] = lessonBillingSetup(20);

    storePayment($student, $class)
        ->assertSessionHasErrors('package_lessons');

    expect(Payment::query()->count())->toBe(0);
});

test('duplicate payment submit within short window is rejected', function () {
    // 老仓 PaymentConcurrencyAndRefundAmountTest 移植：相同 payload 短窗口重复提交 → 拒绝
    ['student' => $student, 'class' => $class] = lessonBillingSetup();

    $payload = [
        'student_id' => $student->id,
        'course_class_id' => $class->id,
        'billing_mode' => 'lessons',
        'package_lessons' => 10,
        'unit_price' => 50,
        'payment_method' => 'cash',
        'payment_date' => '2026-09-01',
    ];

    // lessons 轨无锚点封顶，同 payload 永远业务有效 → 幂等 cache 是第一道防线
    actingAs($this->admin)->post('/admin/billing/payments', $payload)->assertRedirect();

    actingAs($this->admin)->post('/admin/billing/payments', $payload)
        ->assertSessionHasErrors('student_id');

    expect(Payment::query()->where('lessons_purchased', 10)->count())->toBe(1);
});
test('course finished rejects payment writes', function () {
    ['student' => $student, 'course' => $course, 'class' => $class] = lessonBillingSetup();
    $course->update(['status' => 'finished']);

    storePayment($student, $class)
        ->assertSessionHasErrors('course_class_id');

    expect(Payment::query()->count())->toBe(0);
});

test('quote api exposes anchor breakdown for full billing', function () {
    // 老仓 BillingCreatePreferenceTest quote 用例移植
    ['student' => $student, 'class' => $class, 'dates' => $dates] = (function () {
        ['student' => $student, 'course' => $course, 'class' => $class] = lessonBillingSetup();

        foreach (array_slice($class->class_dates, 0, 5) as $day) {
            DB::table('attendance_records')->insert([
                'student_id' => $student->id,
                'course_class_id' => $class->id,
                'class_date' => $day,
                'status' => 'present',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return ['student' => $student, 'class' => $class, 'dates' => $class->class_dates];
    })();

    $response = actingAs($this->admin)
        ->get("/admin/billing/payments/quote?student_id={$student->id}&course_class_id={$class->id}&billing_mode=full&unit_price=50&payment_date=2026-09-11")
        ->assertOk()
        ->json();

    expect($response['past_attended'])->toBe(5)
        ->and($response['leave_before'])->toBe(0)
        ->and($response['billable_lessons'])->toBe(20)
        ->and($response['original_amount'])->toEqual(1000.0);
});

test('lessons quote api returns N times unit price', function () {
    ['student' => $student, 'class' => $class] = lessonBillingSetup();

    $response = actingAs($this->admin)
        ->get("/admin/billing/payments/quote?student_id={$student->id}&course_class_id={$class->id}&billing_mode=lessons&package_lessons=20")
        ->assertOk()
        ->json();

    expect($response['billable_lessons'])->toBe(20)
        ->and($response['original_amount'])->toEqual(1000.0)
        ->and($response['billing_mode'])->toBe('lessons');
});

test('权限：teacher 不能创建缴费', function () {
    ['student' => $student, 'class' => $class] = lessonBillingSetup();
    $teacherUser = User::factory()->role(UserRole::Teacher)->create();

    actingAs($teacherUser)
        ->post('/admin/billing/payments', [
            'student_id' => $student->id,
            'course_class_id' => $class->id,
            'billing_mode' => 'full',
            'package_lessons' => 20,
            'unit_price' => 50,
            'payment_method' => 'cash',
            'payment_date' => '2026-09-01',
        ])
        ->assertForbidden();

    expect(Payment::query()->count())->toBe(0);
});

test('payments index page renders with filters', function () {
    ['student' => $student, 'class' => $class] = lessonBillingSetup();

    storePayment($student, $class)->assertRedirect();

    actingAs($this->admin)
        ->get('/admin/billing/payments')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('billing/Payments/Index')
            ->has('payments.data', 1)
            ->where('payments.data.0.final_amount', 1000)
            ->where('payments.data.0.student.name', '课次账单学员'));

    // 支付方式筛选
    actingAs($this->admin)
        ->get('/admin/billing/payments?payment_method=alipay')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->has('payments.data', 0));
});

test('payments create page renders wizard with anchor quote', function () {
    ['student' => $student, 'class' => $class] = lessonBillingSetup(3);

    actingAs($this->admin)
        ->get("/admin/billing/payments/create?student_id={$student->id}&course_class_id={$class->id}")
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('billing/Payments/Create')
            ->where('student.lesson_credit', 3)
            ->where('preferredBillingMode', 'full')
            ->where('quote.billable_lessons', 17));

    // 无参数骨架
    actingAs($this->admin)
        ->get('/admin/billing/payments/create')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('quote.billable_lessons', 0)
            ->where('student', null));
});

test('payments show page renders detail', function () {
    ['student' => $student, 'class' => $class] = lessonBillingSetup();

    storePayment($student, $class)->assertRedirect();

    $payment = Payment::query()->where('student_id', $student->id)->sole();

    actingAs($this->admin)
        ->get("/admin/billing/payments/{$payment->id}")
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('billing/Payments/Show')
            ->where('payment.id', $payment->id)
            ->where('payment.final_amount', 1000)
            ->where('payment.student.name', '课次账单学员'));
});

test('课程结课后欠课可从缴费页收口：仅允许结清欠款，零余额仍拒', function () {
    ['student' => $student, 'class' => $class, 'course' => $course] = lessonBillingSetup();

    // 制造欠课：负余额 3 节（已上未付；applyDelta 不允许负余额，直接落账）
    seedCourseCredit($student, $course->id, -3);

    // 课程结课
    $course->update(['status' => 'finished']);

    // 零欠款学员（余额为正）在结课课程缴费仍被拒
    $student2 = Student::create(['name' => '结课余额学员', 'parent_name' => 'p', 'parent_phone' => '13100002222']);
    DB::table('enrollments')->insert([
        'course_class_id' => $class->id, 'course_id' => $course->id, 'student_id' => $student2->id,
        'status' => 'finished', 'payment_status' => 'paid',
        'enrolled_at' => '2026-09-01', 'created_at' => now(), 'updated_at' => now(),
    ]);
    app(CreditLedgerService::class)->applyDelta(
        $student2, LedgerType::Opening, 5, $course->id, ['courseClassId' => $class->id],
    );

    storePayment($student2, $class, ['package_lessons' => 5])->assertSessionHasErrors('course_class_id');

    // 欠课学员可收口：3 节 × ¥50 = ¥150，余额归零
    storePayment($student, $class, ['package_lessons' => 3])->assertRedirect();

    $payment = Payment::query()->where('student_id', $student->id)->sole();
    expect((float) $payment->final_amount)->toBe(150.0)
        ->and($payment->lessons_purchased)->toBe(3)
        ->and(app(CreditLedgerService::class)->balanceFor($student->id, $course->id))->toBe(0);
});

test('欠费名单含结课报名学员：结课欠款随人走', function () {
    ['student' => $student, 'class' => $class, 'course' => $course] = lessonBillingSetup();

    // 欠课 3 节 + 报名 finished（课程结课结算后状态）
    seedCourseCredit($student, $course->id, -3);
    DB::table('enrollments')
        ->where('student_id', $student->id)
        ->update(['status' => 'finished', 'payment_status' => 'overdue']);

    actingAs($this->admin)
        ->get('/admin/billing/overdue')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('billing/Overdue/Index')
            ->has('overdue', 1)
            ->where('overdue.0.student_name', '课次账单学员')
            ->where('overdue.0.lesson_credit', -3));
});
