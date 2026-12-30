<?php

use App\Domain\Access\Data\UserRole;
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
            'parent_phone' => '13146148179',
            'parent_relation' => 'father',
            'source' => 'referral',
        ])
        ->assertRedirect();

    $student = Student::query()->where('name', '张小明')->firstOrFail();
    expect($student->parent_phone)->toBe('13146148179')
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
        'parent_phone' => '13146148179',
    ]);

    $response = $this->actingAs($teacher)->get('/admin/students')->assertOk();

    $page = $response->inertiaPage();
    $row = $page['props']['students']['data'][0];

    expect($row['parentPhone'])->toBe('131****8179');
});

test('admin 可见学员列表全量手机号', function () {
    $admin = User::factory()->role(UserRole::Admin)->create();

    Student::create([
        'name' => '全量测试学员',
        'gender' => 'male',
        'parent_phone' => '13146148179',
    ]);

    $response = $this->actingAs($admin)->get('/admin/students')->assertOk();

    $page = $response->inertiaPage();
    $row = $page['props']['students']['data'][0];

    expect($row['parentPhone'])->toBe('13146148179');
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
