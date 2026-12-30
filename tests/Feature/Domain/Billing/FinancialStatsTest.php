<?php

use App\Domain\Access\Data\UserRole;
use App\Domain\Billing\Data\PaymentStatus;
use App\Domain\Billing\Models\Payment;
use App\Domain\Billing\Services\FinancialStatsService;
use App\Domain\Catalog\Models\Course;
use App\Domain\Scheduling\Models\CourseClass;
use App\Domain\Student\Models\Student;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Inertia\Testing\AssertableInertia;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->admin = User::factory()->role(UserRole::Admin)->create();
});

/**
 * 缴费基座（无需报名——财务报表只读 payments）。
 *
 * @param  array<string, mixed>  $overrides
 */
function statsPayment(array $overrides = []): Payment
{
    $student = Student::create([
        'name' => '报表学员',
        'parent_name' => '家长',
        'parent_phone' => '13100004444',
    ]);

    $course = Course::create([
        'name' => '报表课程',
        'lesson_price' => 100,
        'total_lessons' => 10,
        'is_enrollable' => true,
    ]);

    $class = CourseClass::create([
        'course_id' => $course->id,
        'name' => '报表班级',
        'start_time' => '09:00',
        'end_time' => '10:30',
        'max_students' => 30,
        'class_dates' => ['2026-10-01'],
        'status' => 'active',
    ]);

    return Payment::create([
        'student_id' => $student->id,
        'course_class_id' => $class->id,
        'course_id' => $course->id,
        'package_lessons' => 10,
        'lessons_purchased' => 10,
        'unit_price' => 100,
        'original_amount' => 1000,
        'discount_amount' => 0,
        'final_amount' => 1000,
        'payment_method' => 'wechat',
        'payment_date' => '2026-03-10',
        'status' => PaymentStatus::Paid->value,
        'billing_mode' => 'full',
        ...$overrides,
    ]);
}

test('financial reports expose date filters and count only paid non-carry payments', function () {
    statsPayment([
        'final_amount' => 1000,
        'discount_amount' => 0,
        'original_amount' => 1000,
        'status' => PaymentStatus::Paid->value,
        'payment_date' => '2026-03-10',
    ]);

    statsPayment([
        'final_amount' => 500,
        'discount_amount' => 0,
        'original_amount' => 500,
        'status' => PaymentStatus::Refunded->value,
        'payment_date' => '2026-03-12',
    ]);

    statsPayment([
        'final_amount' => 200,
        'discount_amount' => 0,
        'original_amount' => 200,
        'status' => PaymentStatus::Paid->value,
        'payment_date' => '2026-04-01',
    ]);

    // 结转不计实收
    statsPayment([
        'final_amount' => 700,
        'payment_method' => 'carry',
        'billing_mode' => 'lessons',
        'status' => PaymentStatus::Paid->value,
        'payment_date' => '2026-03-15',
    ]);

    actingAs($this->admin)
        ->get(route('admin.billing.financial-reports.index', [
            'date_from' => '2026-03-01',
            'date_to' => '2026-03-31',
        ]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('billing/FinancialReports/Index')
            ->where('filters.date_from', '2026-03-01')
            ->where('filters.date_to', '2026-03-31')
            ->where('overview.total_revenue', 1000)
            ->where('overview.total_payments', 1)
            ->has('recentPayments', 1)
            ->where('recentPayments.0.id', fn ($id) => $id > 0)
        );
});

test('financial overview today and month respect date filters', function () {
    statsPayment([
        'payment_date' => today()->toDateString(),
        'final_amount' => 100,
    ]);
    statsPayment([
        'payment_date' => now()->subMonths(2)->toDateString(),
        'final_amount' => 500,
    ]);

    $service = app(FinancialStatsService::class);

    $unfiltered = $service->getOverview();
    expect((float) $unfiltered['today_revenue'])->toBe(100.0);

    $historical = $service->getOverview(
        now()->subMonths(3)->startOfDay(),
        now()->subMonths(1)->endOfDay(),
    );

    expect((float) $historical['today_revenue'])->toBe(0.0)
        ->and((float) $historical['month_revenue'])->toBe(0.0)
        ->and((float) $historical['total_revenue'])->toBe(500.0);

    $request = Request::create('/admin/billing/financial-reports', 'GET', [
        'date_from' => now()->subMonths(3)->toDateString(),
        'date_to' => now()->subMonths(1)->toDateString(),
    ]);
    $request->setUserResolver(fn () => $this->admin);

    $report = $service->getReportData($request);
    expect((float) $report['overview']['today_revenue'])->toBe(0.0)
        ->and((float) $report['overview']['total_revenue'])->toBe(500.0);
});

test('monthly and daily revenue aggregate paid payments by period', function () {
    // travelTo 固定「今天」——月/日序列依赖 now()
    Carbon::setTestNow('2026-10-15 12:00:00');

    statsPayment([
        'payment_date' => '2026-10-10',
        'final_amount' => 100,
    ]);
    statsPayment([
        'payment_date' => '2026-10-10',
        'final_amount' => 50.5,
    ]);
    statsPayment([
        'payment_date' => '2026-09-01',
        'final_amount' => 200,
    ]);

    $service = app(FinancialStatsService::class);
    $monthly = collect($service->getMonthlyRevenue(3));
    $daily = collect($service->getDailyRevenue(30));

    expect((float) $monthly->firstWhere('month', '2026-10')['revenue'])->toBe(150.5)
        ->and((float) $monthly->firstWhere('month', '2026-09')['revenue'])->toBe(200.0)
        ->and((float) $daily->firstWhere('date', '2026-10-10')['revenue'])->toBe(150.5);

    Carbon::setTestNow();
});

test('financial report cache is reused until invalidated and writes bump version', function () {
    Cache::flush();

    $request = Request::create('/admin/billing/financial-reports', 'GET');
    $request->setUserResolver(fn () => $this->admin);

    $service = app(FinancialStatsService::class);
    $first = $service->getReportData($request);
    $second = $service->getReportData($request);
    expect($second)->toBe($first);

    // 手动失效：版本 +1
    FinancialStatsService::forgetReportCache();

    $version = (int) Cache::get('financial-report-version');
    expect($version)->toBeGreaterThan(1);
});
