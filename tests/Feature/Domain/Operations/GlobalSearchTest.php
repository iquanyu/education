<?php

use App\Domain\Access\Data\UserRole;
use App\Domain\Catalog\Models\Course;
use App\Domain\Enrollment\Data\EnrollmentStatus;
use App\Domain\Enrollment\Models\Enrollment;
use App\Domain\Faculty\Models\Teacher;
use App\Domain\Scheduling\Models\CourseClass;
use App\Domain\Student\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;

uses(RefreshDatabase::class);

/**
 * ⌘K 命令面板实体检索（/admin/search）：学员/班级/课程 LIKE 各 top 4；
 * teacher 视角只返回本班学员（与 Dashboard 同口径：teacher_id 归属班级的 active 报名）。
 */
beforeEach(function () {
    $this->course = Course::create(['name' => '大拇指作文阅读', 'is_enrollable' => true]);

    $this->ownClass = CourseClass::create([
        'course_id' => $this->course->id,
        'name' => '明珠八点',
        'start_time' => '08:00',
        'end_time' => '09:30',
        'max_students' => 10,
        'class_dates' => ['2026-10-01'],
        'status' => 'active',
    ]);

    $this->otherClass = CourseClass::create([
        'course_id' => $this->course->id,
        'name' => '昆仑三点',
        'start_time' => '15:00',
        'end_time' => '16:30',
        'max_students' => 10,
        'class_dates' => ['2026-10-01'],
        'status' => 'active',
    ]);

    $this->ownStudent = Student::create([
        'name' => '郑博文',
        'parent_name' => '郑志刚',
        'parent_phone' => '13100001111',
        'parent_relation' => 'father',
        'source' => 'other',
        'grade' => '三年级',
    ]);

    $this->otherStudent = Student::create([
        'name' => '郑一鸣',
        'parent_name' => '家长',
        'parent_phone' => '13100002222',
        'parent_relation' => 'father',
        'source' => 'other',
    ]);

    Enrollment::create([
        'student_id' => $this->ownStudent->id,
        'course_class_id' => $this->ownClass->id,
        'course_id' => $this->course->id,
        'status' => EnrollmentStatus::Active,
        'payment_status' => 'pending_payment',
        'enrolled_at' => now(),
    ]);

    Enrollment::create([
        'student_id' => $this->otherStudent->id,
        'course_class_id' => $this->otherClass->id,
        'course_id' => $this->course->id,
        'status' => EnrollmentStatus::Active,
        'payment_status' => 'pending_payment',
        'enrolled_at' => now(),
    ]);
});

test('admin 搜索学员/班级/课程三类结果', function () {
    $admin = User::factory()->role(UserRole::Admin)->create();

    actingAs($admin);

    $response = getJson('/admin/search?q='.urlencode('郑'));
    $response->assertOk();

    $students = collect($response->json('results'))->where('type', 'student');
    expect($students->count())->toBe(2);

    $response = getJson('/admin/search?q='.urlencode('明珠'));
    $classes = collect($response->json('results'))->where('type', 'class');
    expect($classes)->toHaveCount(1);
    expect($classes->first()['title'])->toBe('明珠八点');
    expect($classes->first()['subtitle'])->toBe('大拇指作文阅读');

    $response = getJson('/admin/search?q='.urlencode('作文'));
    $courses = collect($response->json('results'))->where('type', 'course');
    expect($courses)->toHaveCount(1);
});

test('teacher 搜索学员仅限本班', function () {
    $teacherUser = User::factory()->role(UserRole::Teacher)->create();
    $teacher = Teacher::create([
        'name' => '裕米老师',
        'phone' => '13100003333',
        'status' => 'active',
    ]);
    Teacher::query()->whereKey($teacher->id)->update(['user_id' => $teacherUser->id]);
    CourseClass::query()->whereKey($this->ownClass->id)->update(['teacher_id' => $teacher->id]);

    actingAs($teacherUser);

    $response = getJson('/admin/search?q='.urlencode('郑'));
    $students = collect($response->json('results'))->where('type', 'student');
    expect($students)->toHaveCount(1);
    expect($students->first()['title'])->toBe('郑博文');
});

test('空查询返回空结果', function () {
    $admin = User::factory()->role(UserRole::Admin)->create();

    actingAs($admin);

    $response = getJson('/admin/search?q=');
    $response->assertOk();
    expect($response->json('results'))->toBe([]);
});

test('未登录返回 401', function () {
    getJson('/admin/search?q='.urlencode('郑'))->assertUnauthorized();
});
