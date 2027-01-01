<?php

use App\Domain\Access\Data\UserRole;
use App\Domain\Attendance\Data\AttendanceStatus;
use App\Domain\Attendance\Models\AttendanceRecord;
use App\Domain\Billing\Data\PaymentStatus;
use App\Domain\Billing\Models\Payment;
use App\Domain\Billing\Models\PaymentRefund;
use App\Domain\Catalog\Models\Course;
use App\Domain\Enrollment\Data\EnrollmentStatus;
use App\Domain\Enrollment\Data\PaymentStatus as EnrollmentPaymentStatus;
use App\Domain\Enrollment\Models\Enrollment;
use App\Domain\Faculty\Models\Teacher;
use App\Domain\Scheduling\Models\CourseClass;
use App\Domain\Student\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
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
 * 仪表盘（老仓 DashboardTest 5 用例移植，适配新仓 schema：
 * enrollments 表、无 schedule_type、退费走 payment_refunds）。
 */
test('dashboard 统计待缴与欠费报名且不受 pending 缴费单影响', function () {
    $user = User::factory()->role(UserRole::Staff)->create();
    $course = Course::create(['name' => '统计课程', 'is_enrollable' => true]);
    $class = CourseClass::create([
        'course_id' => $course->id,
        'name' => '统计班级',
        'start_time' => '09:00',
        'end_time' => '10:30',
        'max_students' => 10,
        'class_dates' => [today()->toDateString()],
        'status' => 'active',
    ]);

    $pendingStudent = Student::create([
        'name' => '待缴学员',
        'parent_name' => '家长',
        'parent_phone' => '13100001111',
        'parent_relation' => 'father',
        'source' => 'other',
    ]);
    $overdueStudent = Student::create([
        'name' => '欠费学员',
        'parent_name' => '家长',
        'parent_phone' => '13100002222',
        'parent_relation' => 'father',
        'source' => 'other',
    ]);

    Enrollment::create([
        'course_class_id' => $class->id,
        'course_id' => $course->id,
        'student_id' => $pendingStudent->id,
        'status' => EnrollmentStatus::Active,
        'payment_status' => EnrollmentPaymentStatus::PendingPayment,
        'enrolled_at' => today(),
    ]);
    Enrollment::create([
        'course_class_id' => $class->id,
        'course_id' => $course->id,
        'student_id' => $overdueStudent->id,
        'status' => EnrollmentStatus::Active,
        'payment_status' => EnrollmentPaymentStatus::Overdue,
        'enrolled_at' => today()->subDays(10),
    ]);

    actingAs($user)
        ->get('/dashboard')
        ->assertOk()
        ->assertInertia(
            fn (AssertableInertia $page) => $page
                ->component('Dashboard')
                ->where('dashboard.businessStats.pendingPayments', 1)
                ->where('dashboard.businessStats.overduePayments', 1)
                ->has('dashboard.todos'),
        );
});

test('dashboard 今日课表带考勤标记且点名后清除待办', function () {
    $user = User::factory()->role(UserRole::Staff)->create();
    $today = today()->toDateString();

    $course = Course::create(['name' => '考勤课程', 'is_enrollable' => true]);
    $teacher = Teacher::create(['name' => '考勤教师', 'status' => 'active']);
    $class = CourseClass::create([
        'course_id' => $course->id,
        'teacher_id' => $teacher->id,
        'name' => '考勤班级',
        'start_time' => '09:00',
        'end_time' => '10:30',
        'max_students' => 10,
        'class_dates' => [$today],
        'status' => 'active',
    ]);
    $student = Student::create([
        'name' => '考勤学员',
        'parent_name' => '家长',
        'parent_phone' => '13100003333',
        'parent_relation' => 'father',
        'source' => 'other',
    ]);
    Enrollment::create([
        'course_class_id' => $class->id,
        'course_id' => $course->id,
        'student_id' => $student->id,
        'status' => EnrollmentStatus::Active,
        'payment_status' => EnrollmentPaymentStatus::Paid,
        'enrolled_at' => $today,
    ]);

    actingAs($user)
        ->get('/dashboard')
        ->assertOk()
        ->assertInertia(
            fn (AssertableInertia $page) => $page
                ->where('dashboard.businessStats.todayClasses', 1)
                ->where('dashboard.todayClasses.0.id', $class->id)
                ->where('dashboard.todayClasses.0.has_attendance', false)
                ->where('dashboard.todayClasses.0.needs_attendance', true)
                ->where('dashboard.todayClasses.0.teacher_name', '考勤教师'),
        );

    AttendanceRecord::create([
        'student_id' => $student->id,
        'course_class_id' => $class->id,
        'class_date' => $today,
        'status' => AttendanceStatus::Present,
    ]);

    actingAs($user)
        ->get('/dashboard')
        ->assertOk()
        ->assertInertia(
            fn (AssertableInertia $page) => $page
                ->where('dashboard.todayClasses.0.has_attendance', true)
                ->where('dashboard.todayClasses.0.needs_attendance', false),
        );
});

test('dashboard 本月净收入 = 收入 - 本月退费', function () {
    $user = User::factory()->role(UserRole::Staff)->create();

    $course = Course::create(['name' => '净收入课程', 'is_enrollable' => true]);
    $class = CourseClass::create([
        'course_id' => $course->id,
        'name' => '净收入班级',
        'start_time' => '09:00',
        'end_time' => '10:30',
        'max_students' => 10,
        'class_dates' => [today()->toDateString()],
        'status' => 'active',
    ]);
    $student = Student::create([
        'name' => '净收入学员',
        'parent_name' => '家长',
        'parent_phone' => '13100008888',
        'parent_relation' => 'father',
        'source' => 'other',
    ]);

    Payment::create([
        'student_id' => $student->id,
        'course_class_id' => $class->id,
        'course_id' => $course->id,
        'billing_mode' => 'full',
        'final_amount' => 1000,
        'payment_method' => 'cash',
        'payment_date' => '2026-10-01',
        'status' => PaymentStatus::Paid,
        'transaction_no' => 'DASH-1',
    ]);

    $refundedPayment = Payment::create([
        'student_id' => $student->id,
        'course_class_id' => $class->id,
        'course_id' => $course->id,
        'billing_mode' => 'full',
        'final_amount' => 200,
        'payment_method' => 'cash',
        'payment_date' => '2026-09-15',
        'status' => PaymentStatus::Paid,
        'transaction_no' => 'DASH-2',
    ]);
    PaymentRefund::create([
        'payment_id' => $refundedPayment->id,
        'voucher_no' => 'R-DASH-1',
        'student_id' => $student->id,
        'course_class_id' => $class->id,
        'course_id' => $course->id,
        'amount' => 200,
        'refundable_lessons' => 0,
        'refund_method' => 'cash',
        'refund_date' => '2026-10-05',
    ]);

    actingAs($user)
        ->get('/dashboard')
        ->assertOk()
        ->assertInertia(
            fn (AssertableInertia $page) => $page
                ->where('dashboard.businessStats.monthIncome', 1000)
                ->where('dashboard.businessStats.monthRefund', 200)
                ->where('dashboard.businessStats.monthNetIncome', 800),
        );
});

test('teacher 只看本班数据且看不到财务', function () {
    $teacherUser = User::factory()->role(UserRole::Teacher)->create();
    $teacher = Teacher::create(['name' => '本人教师', 'status' => 'active']);
    Teacher::query()->whereKey($teacher->id)->update(['user_id' => $teacherUser->id]);

    $today = today()->toDateString();
    $course = Course::create(['name' => '教师课程', 'is_enrollable' => true]);

    $ownClass = CourseClass::create([
        'course_id' => $course->id,
        'teacher_id' => $teacher->id,
        'name' => '本班',
        'start_time' => '09:00',
        'end_time' => '10:30',
        'max_students' => 10,
        'class_dates' => [$today],
        'status' => 'active',
    ]);
    $otherClass = CourseClass::create([
        'course_id' => $course->id,
        'name' => '他班',
        'start_time' => '14:00',
        'end_time' => '15:30',
        'max_students' => 10,
        'class_dates' => [$today],
        'status' => 'active',
    ]);

    $ownStudent = Student::create([
        'name' => '本班学员',
        'parent_name' => '家长',
        'parent_phone' => '13100004444',
        'parent_relation' => 'father',
        'source' => 'other',
    ]);
    $otherStudent = Student::create([
        'name' => '他班学员',
        'parent_name' => '家长',
        'parent_phone' => '13100005555',
        'parent_relation' => 'father',
        'source' => 'other',
    ]);

    foreach ([[$ownClass, $ownStudent], [$otherClass, $otherStudent]] as [$class, $student]) {
        Enrollment::create([
            'course_class_id' => $class->id,
            'course_id' => $course->id,
            'student_id' => $student->id,
            'status' => EnrollmentStatus::Active,
            'payment_status' => EnrollmentPaymentStatus::PendingPayment,
            'enrolled_at' => $today,
        ]);
    }

    Payment::create([
        'student_id' => $ownStudent->id,
        'course_class_id' => $ownClass->id,
        'course_id' => $course->id,
        'billing_mode' => 'full',
        'final_amount' => 500,
        'payment_method' => 'cash',
        'payment_date' => $today,
        'status' => PaymentStatus::Paid,
        'transaction_no' => 'DASH-3',
    ]);
    Payment::create([
        'student_id' => $otherStudent->id,
        'course_class_id' => $otherClass->id,
        'course_id' => $course->id,
        'billing_mode' => 'full',
        'final_amount' => 900,
        'payment_method' => 'cash',
        'payment_date' => $today,
        'status' => PaymentStatus::Paid,
        'transaction_no' => 'DASH-4',
    ]);

    actingAs($teacherUser)
        ->get('/dashboard')
        ->assertOk()
        ->assertInertia(
            fn (AssertableInertia $page) => $page
                ->where('dashboard.businessStats.todayClasses', 1)
                ->where('dashboard.todayClasses.0.id', $ownClass->id)
                ->where('dashboard.businessStats.pendingPayments', 1)
                ->where('dashboard.canViewFinance', false)
                ->where('dashboard.businessStats.monthIncome', 0)
                ->where('dashboard.stats.total', 1),
        );
});

test('待办中心渲染五类来源与汇总', function () {
    $admin = User::factory()->role(UserRole::Admin)->create();

    $course = Course::create(['name' => '待办课程', 'is_enrollable' => true]);
    $class = CourseClass::create([
        'course_id' => $course->id,
        'name' => '待办班级',
        'start_time' => '09:00',
        'end_time' => '10:30',
        'max_students' => 10,
        'class_dates' => [today()->toDateString()],
        'status' => 'active',
    ]);
    $student = Student::create([
        'name' => '待办学员',
        'parent_name' => '家长',
        'parent_phone' => '13100006666',
        'parent_relation' => 'father',
        'source' => 'other',
    ]);

    Enrollment::create([
        'course_class_id' => $class->id,
        'course_id' => $course->id,
        'student_id' => $student->id,
        'status' => EnrollmentStatus::Active,
        'payment_status' => EnrollmentPaymentStatus::Trial,
        'enrolled_at' => today()->subDay(),
    ]);

    actingAs($admin)
        ->get('/admin/todos')
        ->assertOk()
        ->assertInertia(
            fn (AssertableInertia $page) => $page
                ->component('operations/Todos/Index')
                ->has('todos')
                ->has('summary')
                ->where('summary.trial', 1)
                // 今日未点完 → attendance 待办
                ->where('summary.attendance', 1),
        );
});

test('结课空档期在读学员显示 0/总数——总数不随在读塌零', function () {
    $user = User::factory()->role(UserRole::Staff)->create();
    $course = Course::create(['name' => '结课课程', 'is_enrollable' => true]);

    $class = CourseClass::create([
        'course_id' => $course->id,
        'name' => '结课班级',
        'start_time' => '09:00',
        'end_time' => '10:30',
        'max_students' => 10,
        'class_dates' => [today()->subDay()->toDateString()],
        'status' => 'active',
    ]);

    foreach (['结课甲', '结课乙'] as $name) {
        $student = Student::create([
            'name' => $name, 'parent_name' => '家长', 'parent_phone' => '13100006666',
            'parent_relation' => 'father', 'source' => 'other',
        ]);
        Enrollment::create([
            'course_class_id' => $class->id,
            'course_id' => $course->id,
            'student_id' => $student->id,
            'status' => EnrollmentStatus::Finished,
            'payment_status' => EnrollmentPaymentStatus::Paid,
            'enrolled_at' => today()->subMonth(),
        ]);
    }

    // 没有学员档案（从未报过名）的不计入
    Student::create([
        'name' => '纯档案', 'parent_name' => '家长', 'parent_phone' => '13100007777',
        'parent_relation' => 'father', 'source' => 'other',
    ]);

    actingAs($user)
        ->get('/dashboard')
        ->assertOk()
        ->assertInertia(
            fn (AssertableInertia $page) => $page
                ->where('dashboard.stats.active', 0)
                ->where('dashboard.stats.total', 3),
        );
});
