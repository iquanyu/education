<?php

use App\Domain\Access\Data\UserRole;
use App\Domain\Catalog\Models\Course;
use App\Domain\Faculty\Models\Teacher;
use App\Domain\Scheduling\Models\ClassSubstitution;
use App\Domain\Scheduling\Models\CourseClass;
use App\Domain\Scheduling\Query\ClassQuery;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->admin = User::factory()->role(UserRole::Admin)->create();
    $this->teacherUser = User::factory()->role(UserRole::Teacher)->create();

    $this->course = Course::create(['name' => '围棋启蒙', 'is_enrollable' => true]);
    $this->teacher = Teacher::create(['name' => '原任课教师', 'status' => 'active']);
    Teacher::query()->whereKey($this->teacher->id)->update(['user_id' => $this->teacherUser->id]);
    $this->substitute = Teacher::create(['name' => '代课教师', 'status' => 'active']);

    $this->class = CourseClass::create([
        'course_id' => $this->course->id,
        'teacher_id' => $this->teacher->id,
        'name' => '周六上午班',
        'start_time' => '09:00',
        'end_time' => '10:30',
        'max_students' => 10,
        'class_dates' => [today()->toDateString(), today()->addWeek()->toDateString()],
        'status' => 'active',
    ]);
});

test('安排代课：(class, date) 写入 + 记录原任课教师', function () {
    $date = today()->toDateString();

    actingAs($this->admin)
        ->post("/admin/classes/{$this->class->id}/substitutions", [
            'class_date' => $date,
            'substitute_teacher_id' => $this->substitute->id,
            'note' => '原教师外出培训',
        ])
        ->assertRedirect();

    $row = ClassSubstitution::query()->first();
    expect($row)->not->toBeNull()
        ->and($row->original_teacher_id)->toBe($this->teacher->id)
        ->and($row->substitute_teacher_id)->toBe($this->substitute->id)
        ->and($row->note)->toBe('原教师外出培训')
        ->and($row->created_by)->toBe($this->admin->id);
});

test('安排代课守卫：非课表日期 / 代课=原任课 / 无任课教师 拒绝', function () {
    $notClassDate = today()->addDays(3)->toDateString();

    actingAs($this->admin)
        ->post("/admin/classes/{$this->class->id}/substitutions", [
            'class_date' => $notClassDate,
            'substitute_teacher_id' => $this->substitute->id,
        ])
        ->assertSessionHasErrors('class_date');

    actingAs($this->admin)
        ->post("/admin/classes/{$this->class->id}/substitutions", [
            'class_date' => today()->toDateString(),
            'substitute_teacher_id' => $this->teacher->id,
        ])
        ->assertSessionHasErrors('substitute_teacher_id');

    $noTeacherClass = CourseClass::create([
        'course_id' => $this->course->id,
        'teacher_id' => null,
        'name' => '无教师班',
        'start_time' => '11:00',
        'end_time' => '12:30',
        'max_students' => 10,
        'class_dates' => [today()->toDateString()],
        'status' => 'active',
    ]);
    actingAs($this->admin)
        ->post("/admin/classes/{$noTeacherClass->id}/substitutions", [
            'class_date' => today()->toDateString(),
            'substitute_teacher_id' => $this->substitute->id,
        ])
        ->assertSessionHasErrors('class');

    expect(ClassSubstitution::count())->toBe(0);
});

test('安排代课：同班同日重复提交覆盖更新', function () {
    $date = today()->toDateString();
    $another = Teacher::create(['name' => '第三位教师', 'status' => 'active']);

    actingAs($this->admin)->post("/admin/classes/{$this->class->id}/substitutions", [
        'class_date' => $date,
        'substitute_teacher_id' => $this->substitute->id,
    ])->assertRedirect();

    actingAs($this->admin)->post("/admin/classes/{$this->class->id}/substitutions", [
        'class_date' => $date,
        'substitute_teacher_id' => $another->id,
    ])->assertRedirect();

    expect(ClassSubstitution::count())->toBe(1)
        ->and(ClassSubstitution::first()->substitute_teacher_id)->toBe($another->id);
});

test('安排代课：teacher 越权 403（admin/staff 专属）', function () {
    actingAs($this->teacherUser)
        ->post("/admin/classes/{$this->class->id}/substitutions", [
            'class_date' => today()->toDateString(),
            'substitute_teacher_id' => $this->substitute->id,
        ])
        ->assertForbidden();
});

test('teacherForDate：有代课记录归代课教师，否则归任课教师', function () {
    $query = app(ClassQuery::class);
    $date = today()->toDateString();

    expect($query->teacherForDate($this->class, $date))->toBe($this->teacher->id);

    actingAs($this->admin)->post("/admin/classes/{$this->class->id}/substitutions", [
        'class_date' => $date,
        'substitute_teacher_id' => $this->substitute->id,
    ]);

    expect($query->teacherForDate($this->class, $date))->toBe($this->substitute->id)
        ->and($query->teacherForDate($this->class, today()->addWeek()->toDateString()))
        ->toBe($this->teacher->id);
});

test('班级详情：下发代课记录与可选代课教师（排除原任课）', function () {
    actingAs($this->admin)->post("/admin/classes/{$this->class->id}/substitutions", [
        'class_date' => today()->toDateString(),
        'substitute_teacher_id' => $this->substitute->id,
        'note' => '外出培训',
    ]);

    $page = actingAs($this->admin)
        ->get("/admin/classes/{$this->class->id}")
        ->assertOk()
        ->inertiaPage();

    $subs = $page['props']['substitutions'];
    expect($subs)->toHaveCount(1)
        ->and($subs[0]['substituteTeacherName'])->toBe('代课教师')
        ->and($subs[0]['originalTeacherName'])->toBe('原任课教师')
        ->and($subs[0]['note'])->toBe('外出培训');

    // 可选代课教师不含原任课
    $options = collect($page['props']['substituteTeachers']);
    expect($options->pluck('label')->contains('原任课教师'))->toBeFalse()
        ->and($options->pluck('label')->contains('代课教师'))->toBeTrue();
});
