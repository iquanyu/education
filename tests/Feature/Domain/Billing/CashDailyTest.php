<?php

use App\Domain\Access\Data\UserRole;
use App\Domain\Billing\Data\PaymentStatus;
use App\Domain\Billing\Models\Payment;
use App\Domain\Billing\Models\PaymentRefund;
use App\Domain\Catalog\Models\Course;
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
    $this->staff = User::factory()->role(UserRole::Staff)->create();
});

/**
 * 已缴缴费单基座（老仓 FeatureOptimizationBatch12Test seedPaidPaymentForDailyReport 移植）。
 *
 * @param  array<string, mixed>  $overrides
 * @return array{payment: Payment, student: Student, class: CourseClass}
 */
function seedPaidPaymentForDailyReport(User $cashier, array $overrides = []): array
{
    $student = Student::create([
        'name' => '日报学员',
        'parent_name' => '家长',
        'parent_phone' => '13100003333',
    ]);

    $course = Course::create([
        'name' => '日报课程',
        'lesson_price' => 100,
        'total_lessons' => 10,
        'is_enrollable' => true,
    ]);

    $class = CourseClass::create([
        'course_id' => $course->id,
        'name' => '日报班级',
        'start_time' => '09:00',
        'end_time' => '10:30',
        'max_students' => 30,
        'class_dates' => ['2026-10-20'],
        'status' => 'active',
    ]);

    DB::table('enrollments')->insert([
        'course_class_id' => $class->id,
        'course_id' => $course->id,
        'student_id' => $student->id,
        'status' => 'active',
        'enrolled_at' => '2026-09-01',
        'payment_status' => 'paid',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $payment = Payment::create([
        'student_id' => $student->id,
        'course_class_id' => $class->id,
        'course_id' => $course->id,
        'package_lessons' => 10,
        'lessons_purchased' => 10,
        'unit_price' => 100,
        'original_amount' => 1000,
        'final_amount' => 1000,
        'payment_method' => 'wechat',
        'payment_date' => '2026-10-20',
        'status' => PaymentStatus::Paid->value,
        'billing_mode' => 'full',
        'created_by' => $cashier->id,
        ...$overrides,
    ]);

    return ['payment' => $payment, 'student' => $student, 'class' => $class];
}

test('cash daily report aggregates by method and cashier for a date', function () {
    seedPaidPaymentForDailyReport($this->admin, [
        'final_amount' => 1000,
        'payment_method' => 'wechat',
        'payment_date' => '2026-10-20',
    ]);
    seedPaidPaymentForDailyReport($this->staff, [
        'final_amount' => 500,
        'payment_method' => 'cash',
        'payment_date' => '2026-10-20',
    ]);
    seedPaidPaymentForDailyReport($this->admin, [
        'final_amount' => 200,
        'payment_method' => 'alipay',
        'payment_date' => '2026-10-21',
    ]);

    actingAs($this->admin)
        ->get(route('admin.billing.cash-daily.index', ['date' => '2026-10-20']))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('billing/CashDaily/Index')
            ->where('report.date', '2026-10-20')
            ->where('report.summary.payment_count', 2)
            ->where('report.summary.payment_total', 1500)
            ->where('report.summary.refund_count', 0)
            ->where('report.summary.net_total', 1500)
            ->has('report.by_method', 2)
            ->has('report.by_cashier', 2)
            ->has('report.payments', 2)
        );
});

test('cash daily report can filter by cashier and includes refunds', function () {
    $payment = seedPaidPaymentForDailyReport($this->admin, [
        'final_amount' => 800,
        'payment_date' => '2026-10-22',
        'payment_method' => 'bank',
    ])['payment'];
    seedPaidPaymentForDailyReport($this->staff, [
        'final_amount' => 300,
        'payment_date' => '2026-10-22',
    ]);

    PaymentRefund::create([
        'payment_id' => $payment->id,
        'student_id' => $payment->student_id,
        'course_class_id' => $payment->course_class_id,
        'course_id' => $payment->course_id,
        'voucher_no' => 'RF20261022001',
        'amount' => 200,
        'refund_method' => 'cash',
        'refund_date' => '2026-10-22',
        'created_by' => $this->admin->id,
    ]);

    actingAs($this->admin)
        ->get(route('admin.billing.cash-daily.index', [
            'date' => '2026-10-22',
            'cashier_id' => $this->admin->id,
        ]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('report.summary.payment_count', 1)
            ->where('report.summary.payment_total', 800)
            ->where('report.summary.refund_count', 1)
            ->where('report.summary.refund_total', 200)
            ->where('report.summary.net_total', 600)
            ->has('report.refunds', 1)
            ->where('report.refunds.0.amount', 200)
        );
});

test('cash daily report lists carry payments separately from real income', function () {
    seedPaidPaymentForDailyReport($this->admin, [
        'final_amount' => 400,
        'payment_method' => 'carry',
        'billing_mode' => 'lessons',
        'payment_date' => '2026-10-23',
    ]);
    seedPaidPaymentForDailyReport($this->admin, [
        'final_amount' => 600,
        'payment_method' => 'wechat',
        'payment_date' => '2026-10-23',
    ]);

    actingAs($this->admin)
        ->get(route('admin.billing.cash-daily.index', ['date' => '2026-10-23']))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('report.summary.payment_count', 1)
            ->where('report.summary.payment_total', 600)
            ->where('report.summary.net_total', 600)
            ->where('report.summary.carry_count', 1)
            ->where('report.summary.carry_total', 400)
            ->has('report.carry_payments', 1)
            ->where('report.carry_payments.0.payment_method_label', '课次结转')
        );
});

test('cash daily report export returns an xlsx download', function () {
    seedPaidPaymentForDailyReport($this->admin, [
        'payment_date' => '2026-10-20',
    ]);

    $response = actingAs($this->admin)
        ->get(route('admin.billing.cash-daily.export', ['date' => '2026-10-20']))
        ->assertOk();

    // 中文名走 RFC 5987 filename*；断言 xlsx 与日期前缀
    $disposition = (string) $response->headers->get('Content-Disposition');
    expect($disposition)->toContain('.xlsx')
        ->and($disposition)->toContain('2026-10-20')
        ->and((string) $response->headers->get('Content-Type'))->toContain('spreadsheetml');
});
