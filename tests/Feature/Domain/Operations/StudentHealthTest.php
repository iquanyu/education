<?php

use App\Domain\Access\Data\UserRole;
use App\Domain\Attendance\Data\AttendanceStatus;
use App\Domain\Attendance\Models\AttendanceRecord;
use App\Domain\Catalog\Models\Course;
use App\Domain\Enrollment\Data\EnrollmentStatus;
use App\Domain\Enrollment\Data\PaymentStatus as EnrollmentPaymentStatus;
use App\Domain\Enrollment\Models\Enrollment;
use App\Domain\Operations\Services\StudentHealthService;
use App\Domain\Scheduling\Models\CourseClass;
use App\Domain\Student\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

beforeEach(function () {
    Carbon::setTestNow('2026-10-15 10:00:00');
});

afterEach(function () {
    Carbon::setTestNow();
});

/**
 * 学员健康度（老仓 Wave2FeaturesTest 健康度用例口径移植）。
 */
function healthSeed(string $name, string $phone): Student
{
    return Student::create([
        'name' => $name,
        'parent_name' => '家长',
        'parent_phone' => $phone,
        'parent_relation' => 'father',
        'source' => 'other',
    ]);
}

test('健康度看板标记欠费/低课时/高请假学员且排除结课学员', function () {
    $admin = User::factory()->role(UserRole::Admin)->create();

    $overdueStudent = healthSeed('欠费学员', '13100001111');
    $lowCreditStudent = healthSeed('低课时学员', '13100002222');
    $this->highLeaveStudent = $highLeaveStudent = healthSeed('高请假学员', '13100003333');
    $finishedStudent = healthSeed('结课学员', '13100004444');

    $course = Course::create(['name' => '健康课程', 'is_enrollable' => true]);

    foreach ([$overdueStudent, $lowCreditStudent, $highLeaveStudent, $finishedStudent] as $student) {
        CourseClass::create([
            'course_id' => $course->id,
            'name' => "班-{$student->name}",
            'start_time' => '09:00',
            'end_time' => '10:30',
            'max_students' => 10,
            'class_dates' => [today()->toDateString()],
            'status' => 'active',
        ]);
    }

    // 欠费：active 报名 + payment_status overdue
    $overdueClass = CourseClass::query()->where('name', '班-欠费学员')->first();
    Enrollment::create([
        'course_class_id' => $overdueClass->id,
        'course_id' => $course->id,
        'student_id' => $overdueStudent->id,
        'status' => EnrollmentStatus::Active,
        'payment_status' => EnrollmentPaymentStatus::Overdue,
        'enrolled_at' => today(),
    ]);

    // 低课时：余额 2（阈值 3）
    $lowCreditClass = CourseClass::query()->where('name', '班-低课时学员')->first();
    Enrollment::create([
        'course_class_id' => $lowCreditClass->id,
        'course_id' => $course->id,
        'student_id' => $lowCreditStudent->id,
        'status' => EnrollmentStatus::Active,
        'payment_status' => EnrollmentPaymentStatus::Paid,
        'enrolled_at' => today(),
    ]);
    DB::table('student_course_credits')->insert([
        'student_id' => $lowCreditStudent->id,
        'course_id' => $course->id,
        'lesson_credit' => 2,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    // 高请假：近 30 天 4 次课 3 请假（75% >= 30%）
    $leaveClass = CourseClass::query()->where('name', '班-高请假学员')->first();
    Enrollment::create([
        'course_class_id' => $leaveClass->id,
        'course_id' => $course->id,
        'student_id' => $highLeaveStudent->id,
        'status' => EnrollmentStatus::Active,
        'payment_status' => EnrollmentPaymentStatus::Paid,
        'enrolled_at' => today()->subDays(20),
    ]);
    foreach (['2026-10-01', '2026-10-03', '2026-10-05', '2026-10-07'] as $index => $date) {
        AttendanceRecord::create([
            'student_id' => $highLeaveStudent->id,
            'course_class_id' => $leaveClass->id,
            'class_date' => $date,
            'status' => $index < 3 ? AttendanceStatus::Leave : AttendanceStatus::Present,
        ]);
    }

    // 结课学员（无 active 报名）不进名单
    $finishedClass = CourseClass::query()->where('name', '班-结课学员')->first();
    Enrollment::create([
        'course_class_id' => $finishedClass->id,
        'course_id' => $course->id,
        'student_id' => $finishedStudent->id,
        'status' => EnrollmentStatus::Finished,
        'payment_status' => EnrollmentPaymentStatus::Paid,
        'enrolled_at' => today()->subDays(30),
    ]);

    $service = app(StudentHealthService::class);
    $result = $service->build();

    expect($result['summary']['overdue'])->toBeGreaterThanOrEqual(1)
        ->and($result['summary']['low_credit'])->toBeGreaterThanOrEqual(1)
        ->and($result['summary']['high_leave'])->toBeGreaterThanOrEqual(1)
        ->and(collect($result['students'])->pluck('student_name'))
        ->not->toContain('结课学员')
        ->and(collect($result['students'])->pluck('student_name'))->toContain('欠费学员');

    actingAs($admin)
        ->get('/admin/student-health')
        ->assertOk()
        ->assertInertia(
            fn (AssertableInertia $page) => $page
                ->component('operations/Health/Index')
                ->has('students'),
        );
});
