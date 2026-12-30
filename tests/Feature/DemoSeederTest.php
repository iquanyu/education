<?php

use App\Domain\Access\Data\UserRole;
use App\Domain\Billing\Query\OverdueQuery;
use App\Domain\Billing\Services\FinancialStatsService;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

/**
 * 生产镜像演示数据完整性：seeder 在空库可跑、复式不变量成立、关键页面可渲染。
 */
test('demo seeder populates consistent production-mirror data and pages render', function () {
    $this->seed(DemoSeeder::class);

    // 规模
    expect(DB::table('students')->count())->toBe(20)
        ->and(DB::table('users')->count())->toBe(5)
        ->and(DB::table('course_classes')->count())->toBe(5)
        ->and(DB::table('enrollments')->count())->toBe(20)
        ->and(DB::table('payments')->count())->toBe(21)
        ->and(DB::table('payment_installments')->count())->toBe(9)
        ->and(DB::table('attendance_records')->count())->toBe(609)
        ->and(DB::table('student_credit_ledgers')->count())->toBe(477)
        ->and(DB::table('makeup_classes')->count())->toBe(6);

    // 复式不变量：sum(delta) ≡ lesson_credit
    foreach (DB::table('student_course_credits')->get() as $credit) {
        $sum = (int) DB::table('student_credit_ledgers')
            ->where('student_id', $credit->student_id)
            ->where('course_id', $credit->course_id)
            ->sum('lessons_delta');

        expect($sum)->toBe($credit->lesson_credit);
    }

    // 关键读侧
    $overdue = app(OverdueQuery::class)->overdueStudents();
    expect(count($overdue))->toBeGreaterThan(0);

    $overview = app(FinancialStatsService::class)->getOverview();
    expect((float) $overview['total_revenue'])->toBe(14420.0);

    // 页面渲染（admin 登录）
    $admin = User::factory()->role(UserRole::Admin)->create();

    foreach ([
        '/admin/students',
        '/admin/classes/1',
        '/admin/attendance',
        '/admin/billing/payments',
        '/admin/billing/payments/1',
        '/admin/billing/overdue',
        '/admin/billing/cash-daily',
        '/admin/billing/financial-reports',
    ] as $url) {
        $response = $this->actingAs($admin)->get($url);
        expect($response->status())->toBe(200, "page [{$url}] failed");
    }
});
