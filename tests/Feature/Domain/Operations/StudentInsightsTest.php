<?php

use App\Domain\Access\Data\UserRole;
use App\Domain\Catalog\Models\Course;
use App\Domain\Directory\Models\Community;
use App\Domain\Directory\Models\School;
use App\Domain\Enrollment\Data\EnrollmentStatus;
use App\Domain\Enrollment\Data\PaymentStatus as EnrollmentPaymentStatus;
use App\Domain\Enrollment\Models\Enrollment;
use App\Domain\Operations\Services\StudentInsightsService;
use App\Domain\Scheduling\Models\CourseClass;
use App\Domain\Student\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

/**
 * 学员洞察（老仓 StudentInsightsTest 移植：矩阵/渠道/关系图）。
 */
test('洞察矩阵按学校×年级聚合在读学员', function () {
    $admin = User::factory()->role(UserRole::Admin)->create();

    $schoolA = School::create(['name' => 'A 小学']);
    $schoolB = School::create(['name' => 'B 小学']);

    $course = Course::create(['name' => '洞察课程', 'is_enrollable' => true]);
    $class = CourseClass::create([
        'course_id' => $course->id,
        'name' => '洞察班级',
        'start_time' => '09:00',
        'end_time' => '10:30',
        'max_students' => 20,
        'class_dates' => [today()->toDateString()],
        'status' => 'active',
    ]);

    $enrolled = Student::create([
        'name' => '在读学员',
        'school_id' => $schoolA->id,
        'grade' => '三年级',
        'parent_name' => '家长',
        'parent_phone' => '13100001111',
        'parent_relation' => 'father',
        'source' => 'referral',
    ]);
    Enrollment::create([
        'course_class_id' => $class->id,
        'course_id' => $course->id,
        'student_id' => $enrolled->id,
        'status' => EnrollmentStatus::Active,
        'payment_status' => EnrollmentPaymentStatus::Paid,
        'enrolled_at' => today(),
    ]);

    // 未报名学员不进矩阵（在读口径）
    Student::create([
        'name' => '未报名学员',
        'school_id' => $schoolB->id,
        'grade' => '四年级',
        'parent_name' => '家长',
        'parent_phone' => '13100002222',
        'parent_relation' => 'father',
        'source' => 'other',
    ]);

    actingAs($admin)
        ->get('/admin/insights?tab=matrix')
        ->assertOk()
        ->assertInertia(
            fn (AssertableInertia $page) => $page
                ->component('operations/Insights/Index')
                ->where('matrix.summary.total', 1)
                ->where('matrix.school_columns.0.name', 'A 小学'),
        );
});

test('洞察渠道统计转介绍占比与推荐榜', function () {
    $admin = User::factory()->role(UserRole::Admin)->create();

    $referrer = Student::create([
        'name' => '推荐人',
        'parent_name' => '家长',
        'parent_phone' => '13100003333',
        'parent_relation' => 'father',
        'source' => 'other',
    ]);
    $referred = Student::create([
        'name' => '被推荐人',
        'referred_by_student_id' => $referrer->id,
        'parent_name' => '家长',
        'parent_phone' => '13100004444',
        'parent_relation' => 'father',
        'source' => 'referral',
    ]);

    $service = app(StudentInsightsService::class, ['user' => $admin]);
    $channels = $service->channelStats();

    expect($channels['month_new_total'])->toBeGreaterThanOrEqual(2)
        ->and($channels['month_new_referral'])->toBeGreaterThanOrEqual(1)
        ->and($channels['top_referrers'][0]['name'])->toBe('推荐人')
        ->and($channels['top_referrers'][0]['count'])->toBe(1);
});

test('洞察关系图聚合同学/小区/转介绍', function () {
    $admin = User::factory()->role(UserRole::Admin)->create();
    $school = School::create(['name' => 'C 小学']);
    $community = Community::create(['name' => '阳光小区']);

    $referrer = Student::create([
        'name' => '推荐人甲',
        'school_id' => $school->id,
        'grade' => '五年级',
        'class_name' => '1 班',
        'community_id' => $community->id,
        'parent_name' => '家长',
        'parent_phone' => '13100005555',
        'parent_relation' => 'father',
        'source' => 'other',
    ]);
    $classmate = Student::create([
        'name' => '同学乙',
        'school_id' => $school->id,
        'grade' => '五年级',
        'class_name' => '1 班',
        'parent_name' => '家长',
        'parent_phone' => '13100006666',
        'parent_relation' => 'father',
        'source' => 'other',
    ]);
    $referred = Student::create([
        'name' => '被推荐丙',
        'referred_by_student_id' => $referrer->id,
        'community_id' => $community->id,
        'parent_name' => '家长',
        'parent_phone' => '13100007777',
        'parent_relation' => 'father',
        'source' => 'referral',
    ]);

    $service = app(StudentInsightsService::class, ['user' => $admin]);
    $ego = $service->egoGraph($referrer->id);

    expect($ego)->not->toBeNull()
        ->and($ego['center']['name'])->toBe('推荐人甲')
        ->and($ego['summary']['classmate'])->toBe(1)
        ->and($ego['summary']['referral'])->toBe(1)
        ->and($ego['groups']['classmate'][0]['name'])->toBe('同学乙')
        ->and($ego['groups']['referral'][0]['name'])->toBe('被推荐丙');
});
