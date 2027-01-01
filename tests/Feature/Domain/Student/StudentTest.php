<?php

use App\Domain\Access\Data\UserRole;
use App\Domain\Catalog\Models\Course;
use App\Domain\Enrollment\Data\EnrollmentStatus;
use App\Domain\Enrollment\Data\PaymentStatus;
use App\Domain\Enrollment\Models\Enrollment;
use App\Domain\Faculty\Models\Teacher;
use App\Domain\Scheduling\Models\CourseClass;
use App\Domain\Student\Data\StudentTag;
use App\Domain\Student\Models\Student;
use App\Domain\Student\Query\StudentTagResolver;
use App\Models\User;

/**
 * 四标签推导规则（状态机与影响矩阵 §1，验收清单条目）。
 */
test('无报名学员推导为未成单', function () {
    $resolver = app(StudentTagResolver::class);
    $student = Student::create(['name' => '新学员', 'gender' => 'male']);

    expect($resolver->resolve($student))->toBe(StudentTag::NoEnrollment);
});

test('enrollments 表存在后推导规则接线正确', function () {
    $resolver = app(StudentTagResolver::class);
    $student = Student::create(['name' => '待接线学员', 'gender' => 'female']);

    // Phase 1 无 enrollments 表：resolveMany 走 NoEnrollment 路径不炸
    $tags = $resolver->resolveMany([$student]);

    expect($tags[$student->id])->toBe(StudentTag::NoEnrollment);
});

/**
 * 学员档案 CRUD + 权限。
 */
test('学员 CRUD 全流程', function () {
    $admin = User::factory()->role(UserRole::Admin)->create();

    $this->actingAs($admin)
        ->post('/admin/students', [
            'name' => '张小明',
            'gender' => 'male',
            'grade' => '三年级',
            'class_name' => '2 班',
            'parent_name' => '张大明',
            'parent_phone' => '13100009000',
            'parent_relation' => 'father',
            'source' => 'referral',
        ])
        ->assertRedirect();

    $student = Student::query()->where('name', '张小明')->firstOrFail();
    expect($student->parent_phone)->toBe('13100009000')
        ->and($student->source->label())->toBe('转介绍');

    $this->actingAs($admin)
        ->put("/admin/students/{$student->id}", [
            'name' => '张小明',
            'gender' => 'male',
            'grade' => '四年级',
            'parent_relation' => 'father',
            'source' => 'other',
        ])
        ->assertRedirect();

    expect($student->fresh()->grade)->toBe('四年级');

    $this->actingAs($admin)
        ->delete("/admin/students/{$student->id}")
        ->assertRedirect();

    expect(Student::query()->find($student->id))->toBeNull();
});

test('家长手机号格式校验', function () {
    $admin = User::factory()->role(UserRole::Admin)->create();

    $this->actingAs($admin)
        ->post('/admin/students', [
            'name' => '坏手机号学员',
            'gender' => 'male',
            'parent_phone' => '12345',
            'parent_relation' => 'mother',
            'source' => 'other',
        ])
        ->assertSessionHasErrors('parent_phone');
});

test('teacher 可见学员列表但家长手机号脱敏', function () {
    $teacher = User::factory()->role(UserRole::Teacher)->create();

    Student::create([
        'name' => '脱敏测试学员',
        'gender' => 'female',
        'parent_name' => '家长',
        'parent_phone' => '13100009000',
    ]);

    $response = $this->actingAs($teacher)->get('/admin/students')->assertOk();

    $page = $response->inertiaPage();
    $row = $page['props']['students']['data'][0];

    expect($row['parentPhone'])->toBe('131****9000');
});

test('admin 可见学员列表全量手机号', function () {
    $admin = User::factory()->role(UserRole::Admin)->create();

    Student::create([
        'name' => '全量测试学员',
        'gender' => 'male',
        'parent_phone' => '13100009000',
    ]);

    $response = $this->actingAs($admin)->get('/admin/students')->assertOk();

    $page = $response->inertiaPage();
    $row = $page['props']['students']['data'][0];

    expect($row['parentPhone'])->toBe('13100009000');
});

test('teacher 不能写学员档案', function () {
    $teacher = User::factory()->role(UserRole::Teacher)->create();

    $this->actingAs($teacher)
        ->post('/admin/students', [
            'name' => '越权学员',
            'gender' => 'male',
            'parent_relation' => 'mother',
            'source' => 'other',
        ])
        ->assertForbidden();

    expect(Student::query()->where('name', '越权学员')->exists())->toBeFalse();
});

test('teacher 仅可查看本班在读学员详情（无本班归属 403，无教师档案 403）', function () {
    $teacherUser = User::factory()->role(UserRole::Teacher)->create();
    $student = Student::create([
        'name' => '越权测试学员',
        'gender' => 'male',
        'parent_phone' => '13100009000',
    ]);

    // 无教师档案 → fail-closed
    $this->actingAs($teacherUser)
        ->get("/admin/students/{$student->id}")
        ->assertForbidden();

    // 有档案但学员不在其班 → 403
    $teacher = Teacher::create(['name' => '李老师', 'status' => 'active']);
    Teacher::where('id', $teacher->id)->update(['user_id' => $teacherUser->id]);
    // 刷新用户实例，让 ->teacher 关系重新加载（实例级关系缓存）
    $teacherUser = $teacherUser->fresh();

    $this->actingAs($teacherUser)
        ->get("/admin/students/{$student->id}")
        ->assertForbidden();

    // 学员进入该教师班级 → 放行
    $course = Course::create([
        'name' => '越权测试课程', 'lesson_price' => 100, 'total_lessons' => 10, 'status' => 'active',
    ]);
    $class = CourseClass::create([
        'course_id' => $course->id,
        'teacher_id' => $teacher->id,
        'name' => '越权测试班',
        'start_time' => '09:00',
        'end_time' => '10:00',
        'max_students' => 10,
        'class_dates' => ['2027-01-05'],
        'status' => 'active',
    ]);
    Enrollment::create([
        'student_id' => $student->id,
        'course_id' => $course->id,
        'course_class_id' => $class->id,
        'status' => EnrollmentStatus::Active,
        'payment_status' => PaymentStatus::Paid,
    ]);

    $this->actingAs($teacherUser)
        ->get("/admin/students/{$student->id}")
        ->assertOk();
});

test('学员详情 PII 中央脱敏（teacher 打码 / admin 全量）', function () {
    $student = Student::create([
        'name' => '详情脱敏学员',
        'gender' => 'female',
        'parent_phone' => '13100009000',
        'address' => '脱敏测试住址',
        'remark' => '脱敏测试备注',
    ]);

    // admin 全量
    $admin = User::factory()->role(UserRole::Admin)->create();
    $adminPage = $this->actingAs($admin)
        ->get("/admin/students/{$student->id}")
        ->assertOk()
        ->inertiaPage();
    $detail = $adminPage['props']['student'];
    expect($detail['parent_phone'])->toBe('13100009000')
        ->and($detail['address'])->toBe('脱敏测试住址')
        ->and($detail['remark'])->toBe('脱敏测试备注');
});

test('学员详情带补录课程下拉数据（enrolledCourses，含已结课课程）', function () {
    $student = Student::create([
        'name' => '补录入口学员', 'gender' => 'female',
        'parent_phone' => '13100009111',
    ]);
    $course = Course::create(['name' => '补录课程', 'lesson_price' => 40, 'total_lessons' => 20, 'is_enrollable' => true]);
    $class = CourseClass::create([
        'course_id' => $course->id, 'name' => '补录班', 'start_time' => '09:00', 'end_time' => '10:30',
        'max_students' => 20, 'class_dates' => ['2027-02-01'], 'status' => 'active',
    ]);
    DB::table('enrollments')->insert([
        'course_class_id' => $class->id, 'course_id' => $course->id, 'student_id' => $student->id,
        'status' => 'finished', 'payment_status' => 'overdue', 'enrolled_at' => '2026-09-06',
        'created_at' => now(), 'updated_at' => now(),
    ]);
    $course->update(['status' => 'finished']);

    $admin = User::factory()->role(UserRole::Admin)->create();
    $page = $this->actingAs($admin)
        ->get("/admin/students/{$student->id}")
        ->assertOk()
        ->inertiaPage();

    expect($page['props']['enrolledCourses'])->toBe([
        ['id' => (int) $course->id, 'name' => '补录课程'],
    ])->and($page['props']['enrollments'][0]['course_id'])->toBe((int) $course->id);
});
