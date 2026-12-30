<?php

use App\Domain\Access\Data\UserRole;
use App\Domain\Catalog\Models\Course;
use App\Domain\Faculty\Models\Teacher;
use App\Domain\Scheduling\Data\ClassStatus;
use App\Domain\Scheduling\Models\CourseClass;
use App\Domain\Scheduling\Models\CourseClassSuspension;
use App\Domain\Student\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->admin = User::factory()->role(UserRole::Admin)->create();
    $this->teacherUser = User::factory()->role(UserRole::Teacher)->create();

    $this->course = Course::create(['name' => '围棋启蒙', 'is_enrollable' => true]);

    $this->teacher = Teacher::create(['name' => '授课教师', 'status' => 'active']);

    $this->class = CourseClass::create([
        'course_id' => $this->course->id,
        'teacher_id' => $this->teacher->id,
        'name' => '周六上午班',
        'start_time' => '09:00',
        'end_time' => '10:30',
        'max_students' => 2,
        'class_dates' => ['2027-01-02', '2027-01-09', '2027-01-16'],
        'status' => 'active',
    ]);
});

test('停课动作：写开放区间 + status 派生为 inactive', function () {
    actingAs($this->admin)
        ->post("/admin/classes/{$this->class->id}/suspend", [
            'reason' => '教师外出培训',
            'started_on' => '2027-01-05',
        ])
        ->assertRedirect();

    $class = $this->class->fresh();
    expect($class->status)->toBe(ClassStatus::Inactive);

    $suspension = CourseClassSuspension::query()->where('course_class_id', $class->id)->first();
    expect($suspension)
        ->not->toBeNull()
        ->and($suspension->started_on->toDateString())->toBe('2027-01-05')
        ->and($suspension->ended_on)->toBeNull()
        ->and($suspension->reason)->toBe('教师外出培训')
        ->and($suspension->suspended_by)->toBe($this->admin->id);
});

test('停课守卫：已结课/已停课班级拒绝停课', function () {
    $this->class->update(['status' => ClassStatus::Finished]);

    actingAs($this->admin)
        ->post("/admin/classes/{$this->class->id}/suspend")
        ->assertSessionHasErrors('class');

    $this->class->update(['status' => ClassStatus::Inactive]);
    DB::table('course_class_suspensions')->insert([
        'course_class_id' => $this->class->id,
        'started_on' => '2027-01-05',
        'reason' => null,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    actingAs($this->admin)
        ->post("/admin/classes/{$this->class->id}/suspend")
        ->assertSessionHasErrors('class');

    expect(DB::table('course_class_suspensions')->where('course_class_id', $this->class->id)->count())->toBe(1);
});

test('复课动作：关区间 + status 回 active + 区间止于复课前一天', function () {
    actingAs($this->admin)->post("/admin/classes/{$this->class->id}/suspend", ['started_on' => '2027-01-05']);
    actingAs($this->admin)
        ->post("/admin/classes/{$this->class->id}/resume", ['resumed_on' => '2027-01-10'])
        ->assertRedirect();

    $class = $this->class->fresh();
    expect($class->status)->toBe(ClassStatus::Active);

    $suspension = CourseClassSuspension::query()->where('course_class_id', $class->id)->first();
    expect($suspension->ended_on?->toDateString())->toBe('2027-01-09')
        ->and($suspension->resumed_by)->toBe($this->admin->id);
});

test('复课冲突重检：停课期间时段被占用则硬阻断', function () {
    actingAs($this->admin)->post("/admin/classes/{$this->class->id}/suspend", ['started_on' => '2027-01-01']);

    // 停课期间，另一班级占用了同一教师同一时段（冲突校验只对 active 生效，可创建）
    CourseClass::create([
        'course_id' => $this->course->id,
        'teacher_id' => $this->teacher->id,
        'name' => '占用时段的班',
        'start_time' => '09:00',
        'end_time' => '10:30',
        'max_students' => 0,
        'class_dates' => ['2027-01-09', '2027-01-16'],
        'status' => 'active',
    ]);

    // 复课：剩余课表（01-09/01-16）与占用班撞车 → 硬阻断，状态不变
    actingAs($this->admin)
        ->post("/admin/classes/{$this->class->id}/resume", ['resumed_on' => '2027-01-08'])
        ->assertSessionHasErrors('class');

    $class = $this->class->fresh();
    expect($class->status)->toBe(ClassStatus::Inactive);

    $suspension = DB::table('course_class_suspensions')->where('course_class_id', $class->id)->first();
    expect($suspension->ended_on)->toBeNull();
});

test('复课通过：剩余课表无冲突则成功，已上过的课次不参与校验', function () {
    actingAs($this->admin)->post("/admin/classes/{$this->class->id}/suspend", ['started_on' => '2027-01-03']);

    // 只占用 01-02（本班已上过的课次，不在剩余课表内）
    CourseClass::create([
        'course_id' => $this->course->id,
        'teacher_id' => $this->teacher->id,
        'name' => '占用过去课次的班',
        'start_time' => '09:00',
        'end_time' => '10:30',
        'max_students' => 0,
        'class_dates' => ['2027-01-02'],
        'status' => 'active',
    ]);

    actingAs($this->admin)
        ->post("/admin/classes/{$this->class->id}/resume", ['resumed_on' => '2027-01-08'])
        ->assertRedirect();

    expect($this->class->fresh()->status)->toBe(ClassStatus::Active);
});

test('复课守卫：非停课状态拒绝复课；复课日不能早于停课日', function () {
    actingAs($this->admin)
        ->post("/admin/classes/{$this->class->id}/resume")
        ->assertSessionHasErrors('class');

    actingAs($this->admin)->post("/admin/classes/{$this->class->id}/suspend", ['started_on' => '2027-01-05']);
    actingAs($this->admin)
        ->post("/admin/classes/{$this->class->id}/resume", ['resumed_on' => '2027-01-04'])
        ->assertSessionHasErrors('resumed_on');
});

test('多次停复课各自留痕，历史区间永久只读', function () {
    actingAs($this->admin)->post("/admin/classes/{$this->class->id}/suspend", ['started_on' => '2027-01-03']);
    actingAs($this->admin)->post("/admin/classes/{$this->class->id}/resume", ['resumed_on' => '2027-01-08']);
    actingAs($this->admin)->post("/admin/classes/{$this->class->id}/suspend", ['started_on' => '2027-01-10', 'reason' => '第二次停课']);
    actingAs($this->admin)->post("/admin/classes/{$this->class->id}/resume", ['resumed_on' => '2027-01-12']);

    $rows = CourseClassSuspension::query()
        ->where('course_class_id', $this->class->id)
        ->orderBy('id')
        ->get();

    expect($rows)->toHaveCount(2)
        ->and($rows[0]->started_on->toDateString())->toBe('2027-01-03')
        ->and($rows[0]->ended_on?->toDateString())->toBe('2027-01-07')
        ->and($rows[1]->reason)->toBe('第二次停课')
        ->and($rows[1]->ended_on?->toDateString())->toBe('2027-01-11');
});

test('排课写入守卫：停课/结课班级不能编辑排课', function () {
    $payload = [
        'course_id' => $this->course->id,
        'name' => '改名尝试',
        'start_time' => '09:00',
        'end_time' => '10:30',
        'max_students' => 2,
        'extra_dates' => ['2027-02-01'],
    ];

    actingAs($this->admin)->post("/admin/classes/{$this->class->id}/suspend", ['started_on' => '2027-01-05']);

    actingAs($this->admin)
        ->put("/admin/classes/{$this->class->id}", $payload)
        ->assertSessionHasErrors('class');

    $this->class->fresh()->update(['status' => ClassStatus::Finished]);
    actingAs($this->admin)
        ->put("/admin/classes/{$this->class->id}", $payload)
        ->assertSessionHasErrors('class');

    expect($this->class->fresh()->name)->toBe('周六上午班');
});

test('停课班禁收新报名（既有 Enrollment 守卫接线）', function () {
    actingAs($this->admin)->post("/admin/classes/{$this->class->id}/suspend", ['started_on' => '2027-01-05']);

    $student = Student::create([
        'name' => '测试学员',
        'parent_name' => '家长',
        'parent_phone' => '13100001111',
    ]);

    actingAs($this->admin)
        ->post("/admin/classes/{$this->class->id}/enrollments", [
            'student_id' => $student->id,
            'intent' => 'enroll',
        ])
        ->assertSessionHasErrors();
});

test('权限：teacher 不能停课/复课（写操作 admin/staff）', function () {
    actingAs($this->teacherUser)
        ->post("/admin/classes/{$this->class->id}/suspend")
        ->assertForbidden();

    actingAs($this->teacherUser)
        ->post("/admin/classes/{$this->class->id}/resume")
        ->assertForbidden();
});

test('班级详情页：停课中显示开放区间，复课后显示历史区间', function () {
    actingAs($this->admin)->post("/admin/classes/{$this->class->id}/suspend", [
        'reason' => '教师外出',
        'started_on' => '2027-01-05',
    ]);

    $page = actingAs($this->admin)
        ->get("/admin/classes/{$this->class->id}")
        ->assertOk()
        ->inertiaPage();

    $suspensions = $page['props']['suspensions'];
    expect($suspensions)->toHaveCount(1)
        ->and($suspensions[0]['endedOn'])->toBeNull()
        ->and($suspensions[0]['reason'])->toBe('教师外出');

    actingAs($this->admin)->post("/admin/classes/{$this->class->id}/resume", ['resumed_on' => '2027-01-10']);

    $page = actingAs($this->admin)
        ->get("/admin/classes/{$this->class->id}")
        ->assertOk()
        ->inertiaPage();

    expect($page['props']['suspensions'][0]['endedOn'])->toBe('2027-01-09');
});
