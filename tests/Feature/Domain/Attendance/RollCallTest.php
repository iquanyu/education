<?php

use App\Domain\Access\Data\UserRole;
use App\Domain\Catalog\Models\Course;
use App\Domain\Faculty\Models\Teacher;
use App\Domain\Scheduling\Data\ClassStatus;
use App\Domain\Scheduling\Models\CourseClass;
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
    // teacherUser 与 teacher 档案绑定（本班任课；User::teacher 为 HasOne，写 FK）
    Teacher::query()->whereKey($this->teacher->id)->update(['user_id' => $this->teacherUser->id]);

    // 课表覆盖今天：点名无需补录窗口特判
    $today = today()->toDateString();
    $yesterday = today()->subDay()->toDateString();

    $this->class = CourseClass::create([
        'course_id' => $this->course->id,
        'teacher_id' => $this->teacher->id,
        'name' => '周六上午班',
        'start_time' => '09:00',
        'end_time' => '10:30',
        'max_students' => 10,
        'class_dates' => [$yesterday, $today],
        'status' => 'active',
    ]);

    $this->studentA = Student::create([
        'name' => '学员甲',
        'parent_name' => '家长甲',
        'parent_phone' => '13100001111',
    ]);
    $this->studentB = Student::create([
        'name' => '学员乙',
        'parent_name' => '家长乙',
        'parent_phone' => '13100002222',
    ]);

    // 两名学员均在读（报名日为昨天，覆盖今天课次）
    foreach ([$this->studentA, $this->studentB] as $i => $student) {
        DB::table('enrollments')->insert([
            'course_class_id' => $this->class->id,
            'course_id' => $this->course->id,
            'student_id' => $student->id,
            'status' => 'active',
            'payment_status' => 'pending_payment',
            'enrolled_at' => $yesterday,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
});

function rollCallPayload(CourseClass $class, string $date, array $students): array
{
    $attendances = [];

    foreach ($students as $studentId => $status) {
        $attendances[$studentId] = ['status' => $status, 'remark' => null];
    }

    return [
        'course_class_id' => $class->id,
        'class_date' => $date,
        'attendances' => $attendances,
    ];
}

/**
 * date cast 存库带时间部分（'Y-m-d 00:00:00'），DB 直查用半开区间。
 */
function attendanceRowOnDate(int $studentId, string $date): ?object
{
    return DB::table('attendance_records')
        ->where('student_id', $studentId)
        ->where('class_date', '>=', $date)
        ->where('class_date', '<', date('Y-m-d', strtotime($date.' +1 day')))
        ->first();
}

test('点名：保存出勤与请假，幂等 upsert 唯一记录 + 留痕首次历史', function () {
    $today = today()->toDateString();

    actingAs($this->admin)
        ->post('/admin/attendance/roll-call', rollCallPayload($this->class, $today, [
            $this->studentA->id => 'present',
            $this->studentB->id => 'leave',
        ]))
        ->assertRedirect();

    expect(DB::table('attendance_records')->where('course_class_id', $this->class->id)->count())->toBe(2);

    $recordA = attendanceRowOnDate($this->studentA->id, $today);
    expect($recordA->status)->toBe('present')
        ->and($recordA->check_in_time)->not->toBeNull();

    $recordB = attendanceRowOnDate($this->studentB->id, $today);
    expect($recordB->status)->toBe('leave')
        ->and($recordB->check_in_time)->toBeNull();

    // 首次录入：from_status 为空
    expect(DB::table('attendance_record_histories')->where('course_class_id', $this->class->id)->count())->toBe(2);
    $firstHistory = DB::table('attendance_record_histories')
        ->where('student_id', $this->studentA->id)
        ->first();
    expect($firstHistory->from_status)->toBeNull()
        ->and($firstHistory->to_status)->toBe('present')
        ->and($firstHistory->changed_by)->toBe($this->admin->id);

    // 幂等：同一天重复提交同状态，不产生新记录、不产生新历史
    actingAs($this->admin)
        ->post('/admin/attendance/roll-call', rollCallPayload($this->class, $today, [
            $this->studentA->id => 'present',
            $this->studentB->id => 'leave',
        ]))
        ->assertRedirect();

    expect(DB::table('attendance_records')->count())->toBe(2)
        ->and(DB::table('attendance_record_histories')->count())->toBe(2);
});

test('点名改签：present 改 leave 记一条 from→to 历史', function () {
    $today = today()->toDateString();

    actingAs($this->admin)
        ->post('/admin/attendance/roll-call', rollCallPayload($this->class, $today, [
            $this->studentA->id => 'present',
        ]))
        ->assertRedirect();

    actingAs($this->admin)
        ->post('/admin/attendance/roll-call', rollCallPayload($this->class, $today, [
            $this->studentA->id => 'leave',
        ]))
        ->assertRedirect();

    expect(DB::table('attendance_records')->count())->toBe(1);

    $histories = DB::table('attendance_record_histories')
        ->where('student_id', $this->studentA->id)
        ->orderBy('id')
        ->get();
    expect($histories)->toHaveCount(2)
        ->and($histories[0]->from_status)->toBeNull()
        ->and($histories[1]->from_status)->toBe('present')
        ->and($histories[1]->to_status)->toBe('leave');
});

test('点名守卫：非上课日 / 未来日期拒绝', function () {
    $notClassDate = today()->addDays(2)->toDateString();
    // 不是课表日期（即便改到过去）
    $randomPast = today()->subDays(10)->toDateString();

    actingAs($this->admin)
        ->post('/admin/attendance/roll-call', rollCallPayload($this->class, $notClassDate, [
            $this->studentA->id => 'present',
        ]))
        ->assertSessionHasErrors('class_date');

    actingAs($this->admin)
        ->post('/admin/attendance/roll-call', rollCallPayload($this->class, $randomPast, [
            $this->studentA->id => 'present',
        ]))
        ->assertSessionHasErrors('class_date');

    expect(DB::table('attendance_records')->count())->toBe(0);
});

test('点名守卫：超出补录窗口的上课日拒绝', function () {
    // 课表里有 40 天前的上课日（窗口 30 天）
    $old = today()->subDays(40)->toDateString();
    $this->class->update(['class_dates' => [$old, today()->toDateString()]]);

    actingAs($this->admin)
        ->post('/admin/attendance/roll-call', rollCallPayload($this->class, $old, [
            $this->studentA->id => 'present',
        ]))
        ->assertSessionHasErrors('class_date');

    expect(DB::table('attendance_records')->count())->toBe(0);
});

test('点名守卫：停课班拒绝点名；复课后历史区间内课次只读（矩阵清单 #7）', function () {
    $today = today()->toDateString();

    // 停课中
    actingAs($this->admin)->post("/admin/classes/{$this->class->id}/suspend", ['started_on' => $today]);

    actingAs($this->admin)
        ->post('/admin/attendance/roll-call', rollCallPayload($this->class, $today, [
            $this->studentA->id => 'present',
        ]))
        ->assertSessionHasErrors('course_class_id');

    // 复课（区间覆盖今天——复课日明天）
    actingAs($this->admin)->post("/admin/classes/{$this->class->id}/resume", ['resumed_on' => today()->addDay()->toDateString()]);

    // 复课后班级 active，但今天仍落在已关闭的停课区间内 → 只读
    expect($this->class->fresh()->status)->toBe(ClassStatus::Active);

    actingAs($this->admin)
        ->post('/admin/attendance/roll-call', rollCallPayload($this->class, $today, [
            $this->studentA->id => 'present',
        ]))
        ->assertSessionHasErrors('course_class_id');

    expect(DB::table('attendance_records')->count())->toBe(0);
});

test('点名守卫：结课班级/课程结课拒绝点名', function () {
    $today = today()->toDateString();

    $this->class->update(['status' => ClassStatus::Finished]);

    actingAs($this->admin)
        ->post('/admin/attendance/roll-call', rollCallPayload($this->class, $today, [
            $this->studentA->id => 'present',
        ]))
        ->assertSessionHasErrors('course_class_id');

    // 班级 active 但课程已结课
    $this->class->update(['status' => ClassStatus::Active]);
    $this->course->update(['status' => 'finished']);

    actingAs($this->admin)
        ->post('/admin/attendance/roll-call', rollCallPayload($this->class, $today, [
            $this->studentA->id => 'present',
        ]))
        ->assertSessionHasErrors('course_class_id');

    expect(DB::table('attendance_records')->count())->toBe(0);
});

test('点名守卫：报名日之前不在读的学员不能点名', function () {
    $today = today()->toDateString();

    // 学员甲报名日是今天之后（未来报名）
    DB::table('enrollments')
        ->where('student_id', $this->studentA->id)
        ->update(['enrolled_at' => today()->addDay()]);

    actingAs($this->admin)
        ->post('/admin/attendance/roll-call', rollCallPayload($this->class, $today, [
            $this->studentA->id => 'present',
            $this->studentB->id => 'present',
        ]))
        ->assertSessionHasErrors();

    expect(DB::table('attendance_records')->count())->toBe(0);
});

test('点名守卫：手选状态仅 present/leave（makeup 只能经补课流程）', function () {
    $today = today()->toDateString();

    actingAs($this->admin)
        ->post('/admin/attendance/roll-call', [
            'course_class_id' => $this->class->id,
            'class_date' => $today,
            'attendances' => [
                $this->studentA->id => ['status' => 'makeup', 'remark' => null],
            ],
        ])
        ->assertSessionHasErrors('attendances.*.status');
});

test('权限：教师可点名本班，不能点名非任教班级', function () {
    $today = today()->toDateString();

    // 本班任课教师（teacherUser 绑定了 teacher 档案）
    actingAs($this->teacherUser)
        ->post('/admin/attendance/roll-call', rollCallPayload($this->class, $today, [
            $this->studentA->id => 'present',
        ]))
        ->assertRedirect();

    expect(DB::table('attendance_records')->count())->toBe(1);

    // 非任教班级
    $otherClass = CourseClass::create([
        'course_id' => $this->course->id,
        'teacher_id' => Teacher::create(['name' => '别的教师', 'status' => 'active'])->id,
        'name' => '别的班',
        'start_time' => '11:00',
        'end_time' => '12:30',
        'max_students' => 10,
        'class_dates' => [$today],
        'status' => 'active',
    ]);

    actingAs($this->teacherUser)
        ->post('/admin/attendance/roll-call', rollCallPayload($otherClass, $today, [
            $this->studentA->id => 'present',
        ]))
        ->assertForbidden();

    // 无任教档案的教师账号一律 403（点名页）
    $noClassTeacher = User::factory()->role(UserRole::Teacher)->create();
    actingAs($noClassTeacher)
        ->get('/admin/attendance/roll-call?class_id='.$this->class->id)
        ->assertForbidden();
});

test('点名页：默认日期为最后一个可点上课日，名单含在读学员与已有记录回填', function () {
    $page = actingAs($this->admin)
        ->get('/admin/attendance/roll-call?class_id='.$this->class->id)
        ->assertOk()
        ->inertiaPage();

    $form = $page['props']['form'];

    expect($form['selectedDate'])->toBe(today()->toDateString())
        ->and($form['availableDates'])->toHaveCount(2)
        ->and($form['students'])->toHaveCount(2)
        // 名单按学员姓名排序（与具体顺序无关的断言）
        ->and(collect($form['students'])->pluck('studentName')->sort()->values()->all())
        ->toBe(['学员乙', '学员甲'])
        ->and($form['students'][0]['status'])->toBe('present');

    // 已有记录回填
    actingAs($this->admin)
        ->post('/admin/attendance/roll-call', rollCallPayload($this->class, today()->toDateString(), [
            $this->studentA->id => 'leave',
        ]));

    $page = actingAs($this->admin)
        ->get('/admin/attendance/roll-call?class_id='.$this->class->id)
        ->assertOk()
        ->inertiaPage();

    $students = collect($page['props']['form']['students'])->keyBy('studentId');
    expect($students[$this->studentA->id]['status'])->toBe('leave')
        ->and($students[$this->studentA->id]['existing'])->toBeTrue()
        ->and($students[$this->studentA->id]['histories'])->toHaveCount(1);
});

test('结课班级点名页转只读历史：名单含 finished 报名且不受补打窗口限制', function () {
    // 结课前先落昨日考勤（结课后再保存会被 RollCallService 结课防线拒绝）
    actingAs($this->admin)
        ->post('/admin/attendance/roll-call', rollCallPayload($this->class, today()->subDay()->toDateString(), [
            $this->studentA->id => 'present',
        ]));

    // 课程与班级结课，报名转 finished
    $this->course->update(['status' => 'finished']);
    $this->class->update(['status' => 'finished']);
    DB::table('enrollments')
        ->where('course_class_id', $this->class->id)
        ->update(['status' => 'finished']);

    // 指定昨日（结课班级不受补打窗口限制，历史日期仍可选可回看）
    $page = actingAs($this->admin)
        ->get('/admin/attendance/roll-call?class_id='.$this->class->id.'&date='.today()->subDay()->toDateString())
        ->assertOk()
        ->inertiaPage();

    $form = $page['props']['form'];

    // readHistory：名单含 finished 报名、全部已上日期可选（窗口限制不适用）
    expect($form['readHistory'])->toBeTrue()
        ->and($form['students'])->toHaveCount(2)
        // 学员甲昨日已点名（existing），学员乙未点
        ->and(collect($form['students'])->keyBy('studentId')[$this->studentA->id]['existing'])->toBeTrue()
        ->and(collect($form['students'])->keyBy('studentId')[$this->studentB->id]['existing'])->toBeFalse()
        // canRecord 关闭（写防线在 RollCallService，前端不给保存入口）
        ->and($page['props']['canRecord'])->toBeFalse();

    // 保存被服务层结课防线拒绝
    actingAs($this->admin)
        ->post('/admin/attendance/roll-call', rollCallPayload($this->class, today()->toDateString(), [
            $this->studentA->id => 'present',
        ]))
        ->assertSessionHasErrors();
});

test('班级详情考勤矩阵：课程结课后仍渲染 finished 报名学员（部分列关系预载回归）', function () {
    // 老师视角：班级页先 load course:id,name（detail 查询）再取考勤矩阵——
    // 部分列加载会让 course.status 为 null，曾导致结课班级矩阵 0 行
    $this->course->update(['status' => 'finished']);
    $this->class->update(['status' => 'finished']);
    DB::table('enrollments')
        ->where('course_class_id', $this->class->id)
        ->update(['status' => 'finished']);

    $page = actingAs($this->admin)
        ->get('/admin/classes/'.$this->class->id)
        ->assertOk()
        ->inertiaPage();

    $matrix = $page['props']['attendanceMatrix'];
    expect($matrix['students'])->toHaveCount(2)
        ->and(collect($matrix['students'])->pluck('studentName')->sort()->values()->all())
        ->toBe(['学员乙', '学员甲']);
});
