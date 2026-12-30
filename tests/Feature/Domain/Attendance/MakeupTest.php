<?php

use App\Domain\Access\Data\UserRole;
use App\Domain\Attendance\Data\MakeupStatus;
use App\Domain\Attendance\Models\AttendanceRecord;
use App\Domain\Attendance\Models\MakeupClass;
use App\Domain\Attendance\Services\SyncsAttendanceConsumption;
use App\Domain\Catalog\Models\Course;
use App\Domain\Faculty\Models\Teacher;
use App\Domain\Scheduling\Data\ClassStatus;
use App\Domain\Scheduling\Models\CourseClass;
use App\Domain\Student\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->admin = User::factory()->role(UserRole::Admin)->create();

    $this->course = Course::create(['name' => '围棋启蒙', 'is_enrollable' => true]);
    $this->teacher = Teacher::create(['name' => '授课教师', 'status' => 'active']);

    $this->today = today()->toDateString();

    $this->classA = CourseClass::create([
        'course_id' => $this->course->id,
        'teacher_id' => $this->teacher->id,
        'name' => '周六上午班',
        'start_time' => '09:00',
        'end_time' => '10:30',
        'max_students' => 10,
        'class_dates' => [$this->today],
        'status' => 'active',
    ]);
    // 同课程同日另一班（不同教师/教室避开冲突）
    $this->classB = CourseClass::create([
        'course_id' => $this->course->id,
        'teacher_id' => Teacher::create(['name' => '教师乙', 'status' => 'active'])->id,
        'name' => '周六下午班',
        'start_time' => '14:00',
        'end_time' => '15:30',
        'max_students' => 10,
        'class_dates' => [$this->today],
        'status' => 'active',
    ]);

    $this->student = Student::create([
        'name' => '学员甲',
        'parent_name' => '家长甲',
        'parent_phone' => '13100001111',
    ]);

    DB::table('enrollments')->insert([
        'course_class_id' => $this->classA->id,
        'course_id' => $this->course->id,
        'student_id' => $this->student->id,
        'status' => 'active',
        'payment_status' => 'pending_payment',
        'enrolled_at' => today()->subDay()->toDateString(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);
});

function schedulePayload(CourseClass $from, CourseClass $to, Student $student, string $date): array
{
    return [
        'student_id' => $student->id,
        'original_class_id' => $from->id,
        'original_date' => $date,
        'makeup_class_id' => $to->id,
        'makeup_date' => $date,
    ];
}

test('安排补课：原班记录锁为 leave（带去向备注）+ 建 pending 补课', function () {
    // 先点名出勤，再安排补课 → 状态翻转 present → leave
    actingAs($this->admin)->post('/admin/attendance/roll-call', [
        'course_class_id' => $this->classA->id,
        'class_date' => $this->today,
        'attendances' => [$this->student->id => ['status' => 'present', 'remark' => null]],
    ])->assertRedirect();

    actingAs($this->admin)
        ->post('/admin/attendance/makeup', schedulePayload($this->classA, $this->classB, $this->student, $this->today))
        ->assertRedirect();

    $makeup = MakeupClass::query()->first();
    expect($makeup)->not->toBeNull()
        ->and($makeup->status)->toBe(MakeupStatus::Pending)
        ->and($makeup->makeup_class_id)->toBe($this->classB->id);

    $record = AttendanceRecord::query()
        ->where('course_class_id', $this->classA->id)
        ->where('student_id', $this->student->id)
        ->first();
    expect($record->status->value)->toBe('leave')
        ->and($record->remark)->toBe('已安排同日补课（待完成）→ 周六下午班');
});

test('安排补课守卫：非同日 / 非同课程 / 目标班课表无该日 / 重复安排 拒绝', function () {
    // 非同日
    actingAs($this->admin)
        ->post('/admin/attendance/makeup', [
            ...schedulePayload($this->classA, $this->classB, $this->student, $this->today),
            'makeup_date' => today()->addDay()->toDateString(),
        ])
        ->assertSessionHasErrors('makeup_date');

    // 非同课程
    $otherCourse = Course::create(['name' => '别的课', 'is_enrollable' => true]);
    $otherCourseClass = CourseClass::create([
        'course_id' => $otherCourse->id,
        'teacher_id' => $this->teacher->id,
        'name' => '别课的班',
        'start_time' => '09:00',
        'end_time' => '10:30',
        'max_students' => 10,
        'class_dates' => [$this->today],
        'status' => 'active',
    ]);
    actingAs($this->admin)
        ->post('/admin/attendance/makeup', schedulePayload($this->classA, $otherCourseClass, $this->student, $this->today))
        ->assertSessionHasErrors('makeup_class_id');

    // 目标班课表无该日
    $noDateClass = CourseClass::create([
        'course_id' => $this->course->id,
        'teacher_id' => $this->teacher->id,
        'name' => '别的日期班',
        'start_time' => '16:00',
        'end_time' => '17:30',
        'max_students' => 10,
        'class_dates' => [today()->addWeek()->toDateString()],
        'status' => 'active',
    ]);
    actingAs($this->admin)
        ->post('/admin/attendance/makeup', schedulePayload($this->classA, $noDateClass, $this->student, $this->today))
        ->assertSessionHasErrors('makeup_class_id');

    // 重复安排
    actingAs($this->admin)
        ->post('/admin/attendance/makeup', schedulePayload($this->classA, $this->classB, $this->student, $this->today))
        ->assertRedirect();

    actingAs($this->admin)
        ->post('/admin/attendance/makeup', schedulePayload($this->classA, $this->classB, $this->student, $this->today))
        ->assertSessionHasErrors('student_id');

    expect(MakeupClass::count())->toBe(1);
});

test('安排补课守卫：补入班当天与教师/教室冲突则硬阻断', function () {
    // 同教师同时段的第三个班（与 classB 同时段撞教师）
    $conflictClass = CourseClass::create([
        'course_id' => $this->course->id,
        'teacher_id' => $this->classB->teacher_id,
        'name' => '与下午班同时段的班',
        'start_time' => '15:00',
        'end_time' => '16:30',
        'max_students' => 10,
        'class_dates' => [$this->today],
        'status' => 'active',
    ]);

    actingAs($this->admin)
        ->post('/admin/attendance/makeup', schedulePayload($this->classA, $conflictClass, $this->student, $this->today))
        ->assertSessionHasErrors('makeup_class_id');

    expect(MakeupClass::count())->toBe(0);
});

test('完成补课：原班改 makeup 展示、补入班建 makeup 记录（净扣一次记补入班）', function () {
    actingAs($this->admin)
        ->post('/admin/attendance/makeup', schedulePayload($this->classA, $this->classB, $this->student, $this->today))
        ->assertRedirect();

    $makeup = MakeupClass::query()->first();

    actingAs($this->admin)
        ->post("/admin/attendance/makeup/{$makeup->id}/complete")
        ->assertRedirect();

    expect($makeup->fresh()->status)->toBe(MakeupStatus::Completed);

    $original = AttendanceRecord::query()
        ->where('course_class_id', $this->classA->id)
        ->where('student_id', $this->student->id)
        ->first();
    expect($original->status->value)->toBe('makeup')
        ->and($original->remark)->toBe('本节已在【周六下午班】补回');

    $target = AttendanceRecord::query()
        ->where('course_class_id', $this->classB->id)
        ->where('student_id', $this->student->id)
        ->first();
    expect($target)->not->toBeNull()
        ->and($target->status->value)->toBe('makeup')
        ->and($target->check_in_time)->not->toBeNull()
        ->and($target->remark)->toBe('补课（来自【周六上午班】）');
});

test('完成补课守卫：仅 pending 可完成；已完成后不能再安排点名覆盖（锁定守卫）', function () {
    actingAs($this->admin)
        ->post('/admin/attendance/makeup', schedulePayload($this->classA, $this->classB, $this->student, $this->today))
        ->assertRedirect();

    $makeup = MakeupClass::query()->first();

    actingAs($this->admin)->post("/admin/attendance/makeup/{$makeup->id}/complete")->assertRedirect();

    // 再次完成 → 拒绝
    actingAs($this->admin)
        ->post("/admin/attendance/makeup/{$makeup->id}/complete")
        ->assertSessionHasErrors('makeup');

    // 已完成补课的学员被点名锁定：只能 makeup 状态，但手选只有 present/leave → 全拒
    actingAs($this->admin)
        ->post('/admin/attendance/roll-call', [
            'course_class_id' => $this->classA->id,
            'class_date' => $this->today,
            'attendances' => [$this->student->id => ['status' => 'present', 'remark' => null]],
        ])
        ->assertSessionHasErrors();

    // 补课访客不能在补入班直接点名
    actingAs($this->admin)
        ->post('/admin/attendance/roll-call', [
            'course_class_id' => $this->classB->id,
            'class_date' => $this->today,
            'attendances' => [$this->student->id => ['status' => 'present', 'remark' => null]],
        ])
        ->assertSessionHasErrors();
});

test('取消补课：记录带历史则回滚原状态，无历史则删除记录', function () {
    // 场景 1：先点名 present，再安排补课（leave 有 from=present 历史）→ 取消恢复 present
    actingAs($this->admin)->post('/admin/attendance/roll-call', [
        'course_class_id' => $this->classA->id,
        'class_date' => $this->today,
        'attendances' => [$this->student->id => ['status' => 'present', 'remark' => null]],
    ]);
    actingAs($this->admin)
        ->post('/admin/attendance/makeup', schedulePayload($this->classA, $this->classB, $this->student, $this->today))
        ->assertRedirect();

    $makeup = MakeupClass::query()->first();

    actingAs($this->admin)->post("/admin/attendance/makeup/{$makeup->id}/cancel")->assertRedirect();

    expect($makeup->fresh()->status)->toBe(MakeupStatus::Cancelled);

    $record = AttendanceRecord::query()
        ->where('course_class_id', $this->classA->id)
        ->where('student_id', $this->student->id)
        ->first();
    expect($record->status->value)->toBe('present');

    // 场景 2：未点名直接安排补课（记录由安排动作创建，无历史）→ 取消删除记录
    MakeupClass::query()->delete();
    AttendanceRecord::query()->delete();
    AttendanceRecord::query()->where('course_class_id', $this->classA->id)->delete();

    actingAs($this->admin)
        ->post('/admin/attendance/makeup', schedulePayload($this->classA, $this->classB, $this->student, $this->today))
        ->assertRedirect();

    $makeup2 = MakeupClass::query()->first();

    actingAs($this->admin)->post("/admin/attendance/makeup/{$makeup2->id}/cancel")->assertRedirect();

    expect(AttendanceRecord::query()
        ->where('course_class_id', $this->classA->id)
        ->where('student_id', $this->student->id)
        ->exists())->toBeFalse();
});

test('课次账钩子契约：补课三操作在事务内触发同步接口（Mockery fake）', function () {
    $calls = collect();

    $fake = new class($calls) implements SyncsAttendanceConsumption
    {
        public function __construct(public Collection $calls) {}

        public function sync(AttendanceRecord $record): void
        {
            $this->calls->push([$record->course_class_id, $record->status->value]);
        }
    };

    $this->app->instance(SyncsAttendanceConsumption::class, $fake);

    // 安排（present → leave：冲正路径）
    actingAs($this->admin)->post('/admin/attendance/roll-call', [
        'course_class_id' => $this->classA->id,
        'class_date' => $this->today,
        'attendances' => [$this->student->id => ['status' => 'present', 'remark' => null]],
    ]);
    actingAs($this->admin)
        ->post('/admin/attendance/makeup', schedulePayload($this->classA, $this->classB, $this->student, $this->today))
        ->assertRedirect();

    $makeup = MakeupClass::query()->first();

    // 完成（原班 leave→makeup + 补入班新建 makeup）
    actingAs($this->admin)->post("/admin/attendance/makeup/{$makeup->id}/complete")->assertRedirect();

    // 取消已完成 → 拒绝（无副作用）
    actingAs($this->admin)
        ->post("/admin/attendance/makeup/{$makeup->id}/cancel")
        ->assertSessionHasErrors('makeup');

    // 断言：点名 1 次（present）+ 安排翻转 1 次（leave）+ 完成 2 次（原班 makeup + 补入班 makeup）
    expect($calls)->toHaveCount(4)
        ->and($calls->get(0))->toBe([$this->classA->id, 'present'])
        ->and($calls->get(1))->toBe([$this->classA->id, 'leave'])
        ->and($calls->get(2))->toBe([$this->classA->id, 'makeup'])
        ->and($calls->get(3))->toBe([$this->classB->id, 'makeup']);
});

test('可选补入班端点：同课程 active 且课表含该日，含余位', function () {
    // 满员班（余位 0 也返回，供展示）与停课班（不返回）
    CourseClass::create([
        'course_id' => $this->course->id,
        'teacher_id' => $this->classB->teacher_id,
        'name' => '晚间班',
        'start_time' => '18:00',
        'end_time' => '19:30',
        'max_students' => 10,
        'class_dates' => [$this->today],
        'status' => ClassStatus::Inactive,
    ]);

    actingAs($this->admin)
        ->get("/admin/attendance/available-makeup-classes?original_class_id={$this->classA->id}&date={$this->today}")
        ->assertOk()
        ->assertJsonStructure(['classes'])
        ->assertJsonPath('classes.0.classId', $this->classB->id)
        ->assertJsonPath('classes.0.availableSpots', 10);
});

test('点名页补课提示：待完成/已补回/访客分组下发', function () {
    actingAs($this->admin)
        ->post('/admin/attendance/makeup', schedulePayload($this->classA, $this->classB, $this->student, $this->today))
        ->assertRedirect();

    $page = actingAs($this->admin)
        ->get("/admin/attendance/roll-call?class_id={$this->classA->id}")
        ->assertOk()
        ->inertiaPage();

    $hints = $page['props']['form']['makeupHints'];
    expect($hints['pending'])->toHaveCount(1)
        ->and($hints['pending'][0]['studentId'])->toBe($this->student->id)
        ->and($hints['pending'][0]['targetClassName'])->toBe('周六下午班')
        ->and($hints['completed'])->toHaveCount(0)
        ->and($hints['visitors'])->toHaveCount(0);

    // 补入班视角：访客提示
    $page = actingAs($this->admin)
        ->get("/admin/attendance/roll-call?class_id={$this->classB->id}")
        ->assertOk()
        ->inertiaPage();

    expect($page['props']['form']['makeupHints']['pending'])->toHaveCount(0)
        ->and($page['props']['form']['makeupHints']['visitors'])->toHaveCount(0); // 未完成不算访客
});
