<?php

use App\Domain\Access\Data\UserRole;
use App\Domain\Catalog\Models\Course;
use App\Domain\Directory\Models\Classroom;
use App\Domain\Faculty\Models\Teacher;
use App\Domain\Scheduling\Data\ClassStatus;
use App\Domain\Scheduling\Models\CourseClass;
use App\Domain\Scheduling\Services\ScheduleService;
use App\Models\User;

beforeEach(function () {
    $this->admin = User::factory()->role(UserRole::Admin)->create();
    $this->teacher = Teacher::create(['name' => '测试教师', 'status' => 'active']);
});

/**
 * 排课日期生成（老仓 ClassScheduleService 行为基准）。
 */
test('按周几生成上课日期并排序去重', function () {
    $service = app(ScheduleService::class);

    // 2026-12-28 是周一；两周的周一/周五
    $dates = $service->generateByWeekdays('2026-12-28', [1, 5], weeks: 2);

    expect($dates)->toBe([
        '2026-12-28', '2027-01-01', '2027-01-04', '2027-01-08',
    ]);
});

test('目标课次优先于周数截断', function () {
    $service = app(ScheduleService::class);

    $dates = $service->generateByWeekdays('2026-12-28', [1], weeks: 10, targetLessons: 3);

    expect($dates)->toBe(['2026-12-28', '2027-01-04', '2027-01-11']);
});

test('排除日剔除 + 加选日合并', function () {
    $service = app(ScheduleService::class);

    $dates = $service->generateByWeekdays(
        '2026-12-28',
        [1],
        weeks: 2,
        extraDates: ['2026-12-30'],
        cancelDates: ['2027-01-04'],
    );

    // 两周周一 = 12/28、1/4；1/4 被排除；加选 12/30
    expect($dates)->toBe(['2026-12-28', '2026-12-30']);
});

test('选了周数或目标课次但没选星期则拒绝', function () {
    $service = app(ScheduleService::class);

    $service->generateByWeekdays('2026-12-28', [], weeks: 2);
})->throws(InvalidArgumentException::class, '请至少选择一个上课星期');

/**
 * 建班守卫（矩阵 #16）。
 */
test('建班全流程：目录可见课程 → 周几排课 → 落库', function () {
    $course = Course::create(['name' => '数学思维', 'is_enrollable' => true]);

    $this->actingAs($this->admin)
        ->post('/admin/classes', [
            'course_id' => $course->id,
            'teacher_id' => $this->teacher->id,
            'name' => '周六上午1班',
            'start_time' => '09:00',
            'end_time' => '10:30',
            'max_students' => 12,
            'weekdays' => [6],
            'start_from' => '2026-12-28',
            'weeks' => 2,
        ])->assertRedirect();

    $class = CourseClass::query()->where('name', '周六上午1班')->first();

    expect($class)->not->toBeNull()
        ->and($class->status)->toBe(ClassStatus::Active)
        // 2026-12-28 起两周的周六：1/2、1/9
        ->and($class->class_dates)->toBe(['2027-01-02', '2027-01-09']);
});

test('停止招生课程不能建新班', function () {
    $course = Course::create(['name' => '停招课程', 'is_enrollable' => false]);

    $this->actingAs($this->admin)
        ->post('/admin/classes', [
            'course_id' => $course->id,
            'name' => '新班',
            'start_time' => '09:00',
            'end_time' => '10:30',
            'max_students' => 12,
            'weekdays' => [6],
            'start_from' => '2026-12-28',
            'weeks' => 2,
        ])->assertSessionHasErrors('course_id');

    expect(CourseClass::query()->exists())->toBeFalse();
});

test('零课次班级拒建：无日期手选模式（老仓零课次守卫回归）', function () {
    $course = Course::create(['name' => '数学思维', 'is_enrollable' => true]);

    $this->actingAs($this->admin)
        ->post('/admin/classes', [
            'course_id' => $course->id,
            'teacher_id' => $this->teacher->id,
            'name' => '无排期班',
            'start_time' => '09:00',
            'end_time' => '10:30',
            'max_students' => 12,
        ])->assertSessionHasErrors('class_dates');

    expect(CourseClass::query()->exists())->toBeFalse();
});

test('零课次班级拒建：周几生成模式规则吞尽全部日期', function () {
    $course = Course::create(['name' => '数学思维', 'is_enrollable' => true]);

    $this->actingAs($this->admin)
        ->post('/admin/classes', [
            'course_id' => $course->id,
            'teacher_id' => $this->teacher->id,
            'name' => '生成零日期班',
            'start_time' => '09:00',
            'end_time' => '10:30',
            'max_students' => 12,
            'weekdays' => [6],
            'start_from' => '2026-12-28',
            'excluded_dates' => ['2027-01-02', '2027-01-09'],
            'weeks' => 1,
        ])->assertSessionHasErrors('class_dates');

    expect(CourseClass::query()->exists())->toBeFalse();
});

test('编辑班级不受课程目录开关影响（停止招生照常交付）', function () {
    $course = Course::create(['name' => '停招课', 'is_enrollable' => false]);
    $class = CourseClass::create([
        'course_id' => $course->id,
        'teacher_id' => $this->teacher->id,
        'name' => '既有班',
        'start_time' => '09:00',
        'end_time' => '10:30',
        'max_students' => 12,
        'class_dates' => ['2027-01-02', '2027-01-09'],
    ]);

    $this->actingAs($this->admin)
        ->put("/admin/classes/{$class->id}", [
            'course_id' => $class->course_id,
            'teacher_id' => $this->teacher->id,
            'name' => '既有班改名',
            'start_time' => '09:00',
            'end_time' => '10:30',
            'max_students' => 15,
            'extra_dates' => ['2027-01-02', '2027-01-09'],
        ])->assertRedirect();

    expect($class->fresh()->name)->toBe('既有班改名')
        ->and((int) $class->fresh()->max_students)->toBe(15);
});

/**
 * 冲突校验（老仓 ScheduleConflictService 行为基准）。
 */
test('同教师同时段同日期冲突被拦截', function () {
    $course = Course::create(['name' => '冲突课A', 'is_enrollable' => true]);
    CourseClass::create([
        'course_id' => $course->id,
        'teacher_id' => $this->teacher->id,
        'name' => '已排班级',
        'start_time' => '09:00',
        'end_time' => '10:30',
        'max_students' => 12,
        'class_dates' => ['2027-01-02'],
    ]);

    $courseB = Course::create(['name' => '冲突课B', 'is_enrollable' => true]);

    $this->actingAs($this->admin)
        ->post('/admin/classes', [
            'course_id' => $courseB->id,
            'teacher_id' => $this->teacher->id, // 同教师
            'name' => '撞车班',
            'start_time' => '10:00', // 重叠 10:00-10:30
            'end_time' => '11:30',
            'max_students' => 12,
            'weekdays' => [6],
            'start_from' => '2027-01-02',
            'weeks' => 1,
        ])->assertSessionHasErrors('class_dates');

    expect(CourseClass::query()->where('name', '撞车班')->doesntExist())->toBeTrue();
});

test('同教师不同时段不冲突', function () {
    $course = Course::create(['name' => '教师课', 'is_enrollable' => true]);
    CourseClass::create([
        'course_id' => $course->id,
        'teacher_id' => $this->teacher->id,
        'name' => '早班',
        'start_time' => '09:00',
        'end_time' => '10:30',
        'max_students' => 12,
        'class_dates' => ['2027-01-02'],
    ]);

    $courseB = Course::create(['name' => '教师课2', 'is_enrollable' => true]);

    $this->actingAs($this->admin)
        ->post('/admin/classes', [
            'course_id' => $courseB->id,
            'teacher_id' => $this->teacher->id,
            'name' => '晚班',
            'start_time' => '10:30', // 无重叠
            'end_time' => '12:00',
            'max_students' => 12,
            'weekdays' => [6],
            'start_from' => '2027-01-02',
            'weeks' => 1,
        ])->assertRedirect();

    expect(CourseClass::query()->where('name', '晚班')->exists())->toBeTrue();
});

test('同教室同时段冲突被拦截', function () {
    $classroom = Classroom::create([
        'name' => 'A101', 'capacity' => 12, 'status' => 'available',
    ]);
    $course = Course::create(['name' => '教室课', 'is_enrollable' => true]);
    CourseClass::create([
        'course_id' => $course->id,
        'name' => '占教室班',
        'classroom_id' => $classroom->id,
        'start_time' => '09:00',
        'end_time' => '10:30',
        'max_students' => 12,
        'class_dates' => ['2027-01-02'],
    ]);

    $courseB = Course::create(['name' => '教室课2', 'is_enrollable' => true]);

    $this->actingAs($this->admin)
        ->post('/admin/classes', [
            'course_id' => $courseB->id,
            'name' => '撞教室班',
            'classroom_id' => $classroom->id, // 同教室，教师不同
            'start_time' => '09:30',
            'end_time' => '11:00',
            'max_students' => 12,
            'weekdays' => [6],
            'start_from' => '2027-01-02',
            'weeks' => 1,
        ])->assertSessionHasErrors('class_dates');
});

test('编辑自己班级不算冲突（excludeClassId）', function () {
    $course = Course::create(['name' => '自编辑课', 'is_enrollable' => true]);
    $class = CourseClass::create([
        'course_id' => $course->id,
        'teacher_id' => $this->teacher->id,
        'name' => '原班',
        'start_time' => '09:00',
        'end_time' => '10:30',
        'max_students' => 12,
        'class_dates' => ['2027-01-02'],
    ]);

    $this->actingAs($this->admin)
        ->put("/admin/classes/{$class->id}", [
            'course_id' => $class->course_id,
            'teacher_id' => $this->teacher->id, // 与自己重叠是允许的
            'name' => '原班改时间',
            'start_time' => '09:00',
            'end_time' => '10:30',
            'max_students' => 12,
            'extra_dates' => ['2027-01-02'],
        ])->assertRedirect();
});

/**
 * 教室删除保护接线（Phase 1 遗留）。
 */
test('有排课的教室拒删', function () {
    $classroom = Classroom::create([
        'name' => '占用教室', 'capacity' => 12, 'status' => 'available',
    ]);
    $course = Course::create(['name' => '占教室课', 'is_enrollable' => true]);
    CourseClass::create([
        'course_id' => $course->id,
        'name' => '占教室班',
        'classroom_id' => $classroom->id,
        'start_time' => '09:00',
        'end_time' => '10:30',
        'max_students' => 12,
        'class_dates' => ['2027-01-02'],
    ]);

    $this->actingAs($this->admin)
        ->delete("/admin/classrooms/{$classroom->id}")
        ->assertSessionHasErrors();

    expect($classroom->fresh())->not->toBeNull();
});

test('无排课教室可删', function () {
    $classroom = Classroom::create([
        'name' => '空闲教室', 'capacity' => 12, 'status' => 'available',
    ]);

    $this->actingAs($this->admin)
        ->delete("/admin/classrooms/{$classroom->id}")
        ->assertRedirect();

    expect(Classroom::query()->find($classroom->id))->toBeNull();
});

/**
 * 权限 + 渲染。
 */
test('teacher 可见班级列表但无写权限', function () {
    $teacher = User::factory()->role(UserRole::Teacher)->create();

    $this->actingAs($teacher)->get('/admin/classes')->assertOk();

    $course = Course::create(['name' => '权限课', 'is_enrollable' => true]);

    $this->actingAs($teacher)
        ->post('/admin/classes', [
            'course_id' => $course->id,
            'name' => '越权班',
            'start_time' => '09:00',
            'end_time' => '10:30',
            'max_students' => 12,
            'weekdays' => [6],
            'start_from' => '2026-12-28',
            'weeks' => 2,
        ])->assertForbidden();

    expect(CourseClass::query()->where('name', '越权班')->doesntExist())->toBeTrue();
});

test('班级列表渲染', function () {
    $course = Course::create(['name' => '渲染课', 'is_enrollable' => true]);
    CourseClass::create([
        'course_id' => $course->id,
        'teacher_id' => $this->teacher->id,
        'name' => '渲染班',
        'start_time' => '09:00',
        'end_time' => '10:30',
        'max_students' => 12,
        'class_dates' => ['2027-01-02', '2027-01-09'],
    ]);

    $page = $this->actingAs($this->admin)
        ->get('/admin/classes')
        ->assertOk()
        ->inertiaPage();

    $row = $page['props']['classes']['data'][0];
    expect($row['courseName'])->toBe('渲染课')
        ->and($row['teacherName'])->toBe('测试教师')
        ->and($row['lessonsCount'])->toBe(2);
});

test('已结课班级拒删', function () {
    $course = Course::create(['name' => '结课班课', 'is_enrollable' => true]);
    $class = CourseClass::create([
        'course_id' => $course->id,
        'name' => '结课班',
        'start_time' => '09:00',
        'end_time' => '10:30',
        'max_students' => 12,
        'class_dates' => ['2027-01-02'],
        'status' => ClassStatus::Finished,
    ]);

    $this->actingAs($this->admin)
        ->delete("/admin/classes/{$class->id}")
        ->assertSessionHasErrors();

    expect(CourseClass::query()->find($class->id))->not->toBeNull();
});
