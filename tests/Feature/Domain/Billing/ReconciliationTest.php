<?php

use App\Domain\Access\Data\UserRole;
use App\Domain\Billing\Data\MatchStatus;
use App\Domain\Billing\Data\PaymentStatus;
use App\Domain\Billing\Models\Payment;
use App\Domain\Billing\Models\PaymentReconciliation;
use App\Domain\Billing\Models\PaymentReconciliationLine;
use App\Domain\Catalog\Models\Course;
use App\Domain\Scheduling\Models\CourseClass;
use App\Domain\Student\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->admin = User::factory()->role(UserRole::Admin)->create();
});

/**
 * 已缴缴费单基座（老仓 FeatureOptimizationBatch11Test makePaidPayment 移植）。
 *
 * @param  array<string, mixed>  $overrides
 * @return array{payment: Payment, student: Student, class: CourseClass}
 */
function makePaidPayment(array $overrides = []): array
{
    $student = Student::create([
        'name' => '对账学员',
        'parent_name' => '家长',
        'parent_phone' => '13100002222',
    ]);

    $course = Course::create([
        'name' => '对账课程',
        'lesson_price' => 100,
        'total_lessons' => 10,
        'is_enrollable' => true,
    ]);

    $class = CourseClass::create([
        'course_id' => $course->id,
        'name' => '对账班级',
        'start_time' => '09:00',
        'end_time' => '10:30',
        'max_students' => 30,
        'class_dates' => ['2026-10-01'],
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
        'payment_date' => '2026-10-05',
        'status' => PaymentStatus::Paid->value,
        'billing_mode' => 'full',
        'created_by' => null,
        ...$overrides,
    ]);

    return ['payment' => $payment, 'student' => $student, 'class' => $class];
}

test('bank statement import matches by transaction number and flags system-only', function () {
    $matched = makePaidPayment([
        'transaction_no' => 'WX20261005001',
    ])['payment'];
    $systemOnly = makePaidPayment([
        'transaction_no' => null,
        'final_amount' => 500,
        'payment_date' => '2026-10-06',
        'payment_method' => 'alipay',
    ])['payment'];

    $csv = implode("\n", [
        '交易日期,金额,流水号,支付方式,对方户名,备注',
        '2026-10-05,1000.00,WX20261005001,微信,张三,',
        '2026-10-07,200.00,WXONLY200,微信,李四,银行有系统无',
    ])."\n";

    $file = UploadedFile::fake()->createWithContent('bank.csv', $csv);

    actingAs($this->admin)
        ->post(route('admin.billing.reconciliations.store'), [
            'name' => '10月对账',
            'date_from' => '2026-10-01',
            'date_to' => '2026-10-31',
            'file' => $file,
        ])
        ->assertRedirect();

    $batch = PaymentReconciliation::query()->first();
    expect($batch)->not->toBeNull()
        ->and($batch->name)->toBe('10月对账')
        ->and($batch->line_count)->toBe(2)
        ->and($batch->matched_count)->toBe(1)
        ->and($batch->unmatched_count)->toBe(1)
        ->and($batch->system_only_count)->toBe(1)
        ->and((float) $batch->bank_total)->toBe(1200.0);

    $matchedLine = PaymentReconciliationLine::query()
        ->where('transaction_no', 'WX20261005001')
        ->first();
    expect($matchedLine->match_status)->toBe(MatchStatus::Matched)
        ->and($matchedLine->payment_id)->toBe($matched->id);

    $unmatchedLine = PaymentReconciliationLine::query()
        ->where('transaction_no', 'WXONLY200')
        ->first();
    expect($unmatchedLine->match_status)->toBe(MatchStatus::Unmatched);

    actingAs($this->admin)
        ->get(route('admin.billing.reconciliations.show', $batch))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('billing/Reconciliations/Show')
            ->where('reconciliation.matched_count', 1)
            ->where('reconciliation.unmatched_count', 1)
            ->where('system_only.0.payment_id', $systemOnly->id)
        );
});

test('bank statement import matches by amount and date when transaction number missing', function () {
    $payment = makePaidPayment([
        'transaction_no' => null,
        'final_amount' => 880,
        'payment_date' => '2026-10-08',
        'payment_method' => 'wechat',
    ])['payment'];

    $csv = implode("\n", [
        '交易日期,金额,流水号,支付方式,对方户名,备注',
        '2026-10-08,880.00,,微信,王五,',
    ])."\n";

    $file = UploadedFile::fake()->createWithContent('bank.csv', $csv);

    actingAs($this->admin)
        ->post(route('admin.billing.reconciliations.store'), [
            'date_from' => '2026-10-01',
            'date_to' => '2026-10-31',
            'file' => $file,
        ])
        ->assertRedirect();

    $line = PaymentReconciliationLine::query()->first();
    expect($line->match_status)->toBe(MatchStatus::Matched)
        ->and($line->payment_id)->toBe($payment->id)
        ->and($line->match_note)->toContain('金额+日期');

    // 行内无流水号不回写缴费单
    $payment->refresh();
    expect($payment->transaction_no)->toBeNull();
});

test('manual match ignore and unmatch work on reconciliation lines', function () {
    $payment = makePaidPayment([
        'final_amount' => 300,
        'payment_date' => '2026-10-09',
    ])['payment'];

    $batch = PaymentReconciliation::create([
        'name' => '手工批次',
        'date_from' => '2026-10-01',
        'date_to' => '2026-10-31',
        'imported_by' => $this->admin->id,
    ]);
    $line = PaymentReconciliationLine::create([
        'payment_reconciliation_id' => $batch->id,
        'row_number' => 1,
        'line_date' => '2026-10-09',
        'amount' => 300,
        'match_status' => MatchStatus::Unmatched->value,
    ]);

    actingAs($this->admin)
        ->post(route('admin.billing.reconciliation-lines.match', $line), [
            'payment_id' => $payment->id,
            'note' => '人工核对',
        ])
        ->assertRedirect(route('admin.billing.reconciliations.show', $batch));

    $line->refresh();
    expect($line->match_status)->toBe(MatchStatus::Matched)
        ->and($line->payment_id)->toBe($payment->id)
        ->and($line->match_note)->toBe('人工核对');

    actingAs($this->admin)
        ->post(route('admin.billing.reconciliation-lines.unmatch', $line))
        ->assertRedirect();

    $line->refresh();
    expect($line->match_status)->toBe(MatchStatus::Unmatched)
        ->and($line->payment_id)->toBeNull();

    actingAs($this->admin)
        ->post(route('admin.billing.reconciliation-lines.ignore', $line), [
            'note' => '手续费',
        ])
        ->assertRedirect();

    $line->refresh();
    expect($line->match_status)->toBe(MatchStatus::Ignored);
});

test('matched line cannot be matched again and payment cannot match two lines', function () {
    $payment = makePaidPayment([
        'final_amount' => 300,
        'payment_date' => '2026-10-09',
    ])['payment'];

    $batch = PaymentReconciliation::create([
        'date_from' => '2026-10-01',
        'date_to' => '2026-10-31',
    ]);
    $matched = PaymentReconciliationLine::create([
        'payment_reconciliation_id' => $batch->id,
        'row_number' => 1,
        'line_date' => '2026-10-09',
        'amount' => 300,
        'match_status' => MatchStatus::Matched->value,
        'payment_id' => $payment->id,
    ]);
    $other = PaymentReconciliationLine::create([
        'payment_reconciliation_id' => $batch->id,
        'row_number' => 2,
        'line_date' => '2026-10-10',
        'amount' => 300,
        'match_status' => MatchStatus::Unmatched->value,
    ]);

    // 已匹配行不可再匹配
    actingAs($this->admin)
        ->post(route('admin.billing.reconciliation-lines.match', $matched), [
            'payment_id' => $payment->id,
        ])
        ->assertInvalid(['payment_id']);

    // 同一缴费单不可匹配第二行
    actingAs($this->admin)
        ->post(route('admin.billing.reconciliation-lines.match', $other), [
            'payment_id' => $payment->id,
        ])
        ->assertInvalid(['payment_id']);
});

test('teachers cannot access payment reconciliations', function () {
    $teacher = User::factory()->role(UserRole::Teacher)->create();

    actingAs($teacher)
        ->get(route('admin.billing.reconciliations.index'))
        ->assertForbidden();
});
