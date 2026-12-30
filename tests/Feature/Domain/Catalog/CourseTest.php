<?php

use App\Domain\Access\Data\UserRole;
use App\Domain\Catalog\Data\CourseStatus;
use App\Domain\Catalog\Models\Course;
use App\Domain\Catalog\Query\CourseQuery;
use App\Models\User;

beforeEach(function () {
    $this->admin = User::factory()->role(UserRole::Admin)->create();
});

/**
 * 课程 CRUD + 目录开关语义（矩阵 #16）。
 */
test('课程 CRUD 全流程', function () {
    $this->actingAs($this->admin)
        ->post('/admin/courses', [
            'name' => '数学思维启蒙',
            'course_type' => 'spring_autumn',
            'grade_type' => 'specific',
            'grade' => '三年级',
            'total_lessons' => 16,
            'lesson_duration' => 90,
            'lesson_price' => 120,
            'is_enrollable' => true,
        ])->assertRedirect();

    $course = Course::query()->where('name', '数学思维启蒙')->first();
    expect($course)->not->toBeNull()
        ->and($course->status)->toBe(CourseStatus::Active)
        ->and($course->is_enrollable)->toBeTrue();

    $this->actingAs($this->admin)
        ->put("/admin/courses/{$course->id}", [
            'name' => '数学思维启蒙（进阶）',
            'course_type' => 'spring_autumn',
            'grade_type' => 'specific',
            'grade' => '四年级',
            'total_lessons' => 16,
            'lesson_duration' => 90,
            'lesson_price' => 140,
            'is_enrollable' => false,
        ])->assertRedirect();

    expect($course->fresh()->name)->toBe('数学思维启蒙（进阶）')
        ->and($course->fresh()->is_enrollable)->toBeFalse();

    $this->actingAs($this->admin)
        ->delete("/admin/courses/{$course->id}")
        ->assertRedirect();

    expect(Course::query()->find($course->id))->toBeNull()
        ->and(Course::withTrashed()->find($course->id))->not->toBeNull();
});

test('status 不可经表单写入（finished 只能由结课流程写入）', function () {
    $this->actingAs($this->admin)
        ->post('/admin/courses', [
            'name' => '恶意注入课程',
            'course_type' => 'spring_autumn',
            'grade_type' => 'general',
            'total_lessons' => 16,
            'lesson_duration' => 90,
            'lesson_price' => 100,
            'is_enrollable' => true,
            'status' => 'finished', // 应被 normalize 丢弃
        ])->assertRedirect();

    $course = Course::query()->where('name', '恶意注入课程')->first();
    expect($course->status)->toBe(CourseStatus::Active);
});

test('通用课程忽略年级，绑定年级缺年级报验证错误', function () {
    $this->actingAs($this->admin)
        ->post('/admin/courses', [
            'name' => '通用课程',
            'course_type' => 'spring_autumn',
            'grade_type' => 'general',
            'grade' => '三年级', // general 应被清空
            'total_lessons' => 16,
            'lesson_duration' => 90,
            'lesson_price' => 100,
            'is_enrollable' => true,
        ])->assertRedirect();

    expect(Course::query()->where('name', '通用课程')->first()->grade)->toBeNull();

    $this->actingAs($this->admin)
        ->post('/admin/courses', [
            'name' => '缺年级课程',
            'course_type' => 'spring_autumn',
            'grade_type' => 'specific',
            'grade' => null,
            'total_lessons' => 16,
            'lesson_duration' => 90,
            'lesson_price' => 100,
            'is_enrollable' => true,
        ])->assertSessionHasErrors('grade');
});

test('已结课课程拒删', function () {
    $course = Course::create([
        'name' => '结课课程',
        'status' => CourseStatus::Finished,
        'is_enrollable' => false,
    ]);

    $this->actingAs($this->admin)
        ->delete("/admin/courses/{$course->id}")
        ->assertSessionHasErrors();

    expect(Course::query()->find($course->id))->not->toBeNull();
});

test('有班级课程拒删（Phase 2 Scheduling 接线后生效）', function () {
    // classes 表尚未落地（Scheduling 域下一任务），此处仅验证守卫存在不炸
    $course = Course::create([
        'name' => '无班级课程',
        'is_enrollable' => true,
    ]);

    $this->actingAs($this->admin)
        ->delete("/admin/courses/{$course->id}")
        ->assertRedirect();

    expect(Course::query()->find($course->id))->toBeNull();
});

/**
 * 权限矩阵。
 */
test('teacher 可见课程列表但无写权限', function () {
    $teacher = User::factory()->role(UserRole::Teacher)->create();

    $this->actingAs($teacher)->get('/admin/courses')->assertOk();

    $this->actingAs($teacher)
        ->post('/admin/courses', [
            'name' => '越权课程',
            'course_type' => 'spring_autumn',
            'grade_type' => 'general',
            'total_lessons' => 16,
            'lesson_duration' => 90,
            'lesson_price' => 100,
            'is_enrollable' => true,
        ])->assertForbidden();

    expect(Course::query()->where('name', '越权课程')->doesntExist())->toBeTrue();
});

test('课程列表渲染与筛选', function () {
    Course::create(['name' => '围棋入门', 'is_enrollable' => true]);
    Course::create(['name' => '围棋进阶', 'is_enrollable' => false]);

    $response = $this->actingAs($this->admin)
        ->get('/admin/courses?search='.urlencode('进阶'))
        ->assertOk();

    $page = $response->inertiaPage();
    $names = array_map(fn ($c) => $c['name'], $page['props']['courses']['data']);
    expect($names)->toBe(['围棋进阶']);
});

test('forSelect 只含目录可见课程', function () {
    $visible = Course::create(['name' => '可见课程', 'is_enrollable' => true]);
    Course::create(['name' => '停止招生', 'is_enrollable' => false]);
    Course::create([
        'name' => '已结课',
        'status' => CourseStatus::Finished,
        'is_enrollable' => true,
    ]);

    $options = app(CourseQuery::class)->forSelect();

    expect(count($options))->toBe(1)
        ->and($options[0]['label'])->toBe('可见课程');
});
