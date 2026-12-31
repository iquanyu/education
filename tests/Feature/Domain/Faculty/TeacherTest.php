<?php

use App\Domain\Access\Data\UserRole;
use App\Domain\Catalog\Models\Course;
use App\Domain\Faculty\Models\Teacher;
use App\Domain\Scheduling\Models\CourseClass;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

/**
 * 教师档案 CRUD + 登录账号联动 + 状态跃迁守卫。
 */
beforeEach(function () {
    $this->admin = User::factory()->role(UserRole::Admin)->create();
});

test('admin 访问教师管理页', function () {
    $this->actingAs($this->admin)->get('/admin/teachers')->assertOk();
});

test('教师详情页：档案 + 任教班级 + 统计', function () {
    $teacher = Teacher::create([
        'name' => '张老师',
        'phone' => '13100009999',
        'email' => 'zhang@example.com',
        'title' => '高级教师',
        'bio' => '作文教学十年',
        'status' => 'active',
    ]);

    $course = Course::create([
        'name' => '详情测试课程',
        'is_enrollable' => true,
    ]);
    CourseClass::create([
        'course_id' => $course->id,
        'teacher_id' => $teacher->id,
        'name' => '详情测试班级',
        'start_time' => '09:00',
        'end_time' => '10:30',
        'max_students' => 10,
        'class_dates' => ['2026-09-01', '2026-09-08'],
        'status' => 'active',
    ]);

    $response = $this->actingAs($this->admin)
        ->get("/admin/teachers/{$teacher->id}")
        ->assertOk();

    $response->assertInertia(
        fn ($page) => $page
            ->where('teacher.name', '张老师')
            ->where('teacher.title', '高级教师')
            ->where('statusLabel', '在职')
            ->has('classes', 1)
            ->where('classes.0.name', '详情测试班级')
            ->where('classes.0.course_name', '详情测试课程')
            ->where('classes.0.lesson_count', 2)
            ->where('classes.0.status_label', '开课中')
            ->where('stats.active_classes', 1)
            ->where('stats.total_classes', 1)
            ->where('stats.total_lessons', 2),
    );
});

test('teacher 角色访问教师详情页 403', function () {
    $teacherUser = User::factory()->role(UserRole::Teacher)->create();
    $teacher = Teacher::create(['name' => '李老师', 'status' => 'active']);

    $this->actingAs($teacherUser)
        ->get("/admin/teachers/{$teacher->id}")
        ->assertForbidden();
});

test('teacher 角色访问教师管理页 403', function () {
    $teacherUser = User::factory()->role(UserRole::Teacher)->create();

    $this->actingAs($teacherUser)->get('/admin/teachers')->assertForbidden();
});

test('创建纯档案教师（不开通登录）', function () {
    $this->actingAs($this->admin)
        ->post('/admin/teachers', [
            'name' => '李老师',
            'title' => '钢琴教师',
            'status' => 'active',
        ])
        ->assertRedirect();

    $teacher = Teacher::query()->where('name', '李老师')->firstOrFail();

    expect($teacher->user_id)->toBeNull()
        ->and($teacher->status->label())->toBe('在职');
});

test('创建教师并同步开通登录账号（手机号 + teacher 角色）', function () {
    $this->actingAs($this->admin)
        ->post('/admin/teachers', [
            'name' => '王老师',
            'phone' => '13900000001',
            'email' => 'wang@example.com',
            'status' => 'active',
            'create_login' => true,
            'login_password' => 'teacher123',
        ])
        ->assertRedirect();

    $teacher = Teacher::query()->where('name', '王老师')->firstOrFail();

    expect($teacher->user_id)->not->toBeNull();

    $user = User::findOrFail($teacher->user_id);

    expect($user->phone)->toBe('13900000001')
        ->and($user->roleEnum())->toBe(UserRole::Teacher);

    // 新账号可用手机号登录（先退出 admin 会话）
    $this->post(route('logout'));
    $this->assertGuest();

    $this->post(route('login.store'), [
        'phone' => '13900000001',
        'password' => 'teacher123',
    ]);

    $this->assertAuthenticatedAs($user);
});

test('开通登录账号强制要求手机号', function () {
    $this->actingAs($this->admin)
        ->post('/admin/teachers', [
            'name' => '无手机号教师',
            'status' => 'active',
            'create_login' => true,
        ])
        ->assertSessionHasErrors('phone');
});

test('手机号已被占用时拒绝开通账号', function () {
    User::factory()->create(['phone' => '13900000002']);

    $this->actingAs($this->admin)
        ->post('/admin/teachers', [
            'name' => '撞号教师',
            'phone' => '13900000002',
            'status' => 'active',
            'create_login' => true,
        ])
        ->assertSessionHasErrors('phone');
});

test('更新教师同步登录账号资料', function () {
    $teacher = Teacher::create([
        'name' => '改名前',
        'phone' => '13900000003',
        'status' => 'active',
    ]);

    $user = User::factory()->role(UserRole::Teacher)->create([
        'name' => '改名前',
        'phone' => '13900000003',
    ]);
    $teacher->update(['user_id' => $user->id]);

    $this->actingAs($this->admin)
        ->put("/admin/teachers/{$teacher->id}", [
            'name' => '改名后',
            'phone' => '13900000004',
            'status' => 'active',
        ])
        ->assertRedirect();

    expect($teacher->fresh()->name)->toBe('改名后')
        ->and($user->fresh()->name)->toBe('改名后')
        ->and($user->fresh()->phone)->toBe('13900000004');
});

test('重置登录密码', function () {
    $user = User::factory()->role(UserRole::Teacher)->create([
        'phone' => '13900000005',
        'password' => Hash::make('old-password'),
    ]);

    $teacher = Teacher::create([
        'name' => '重置密码教师',
        'phone' => '13900000005',
        'user_id' => $user->id,
        'status' => 'active',
    ]);

    $this->actingAs($this->admin)
        ->put("/admin/teachers/{$teacher->id}", [
            'name' => '重置密码教师',
            'status' => 'active',
            'login_password' => 'new-password',
        ])
        ->assertRedirect();

    $this->post(route('logout'));
    $this->assertGuest();

    $this->post(route('login.store'), [
        'phone' => '13900000005',
        'password' => 'new-password',
    ]);

    $this->assertAuthenticatedAs($user);
});

test('非法状态跃迁被拒（AssertTransition）', function () {
    $teacher = Teacher::create([
        'name' => '跃迁教师',
        'status' => 'active',
    ]);

    // active -> inactive 合法
    $this->actingAs($this->admin)
        ->put("/admin/teachers/{$teacher->id}", [
            'name' => '跃迁教师',
            'status' => 'inactive',
        ])
        ->assertRedirect();

    expect($teacher->fresh()->status->label())->toBe('离职');

    // status 字段非法值直接被验证拒
    $this->actingAs($this->admin)
        ->put("/admin/teachers/{$teacher->id}", [
            'name' => '跃迁教师',
            'status' => 'broken',
        ])
        ->assertSessionHasErrors('status');
});

test('删除教师', function () {
    $teacher = Teacher::create(['name' => '待删教师', 'status' => 'active']);

    $this->actingAs($this->admin)
        ->delete("/admin/teachers/{$teacher->id}")
        ->assertRedirect();

    expect(Teacher::query()->find($teacher->id))->toBeNull();
});
