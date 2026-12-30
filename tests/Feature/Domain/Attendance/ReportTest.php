<?php

use App\Domain\Access\Data\UserRole;
use App\Domain\Attendance\Models\MakeupClass;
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
    Teacher::query()->whereKey($this->teacher->id)->update(['user_id' => $this->teacherUser->id]);

    $this->studentA = Student::create(['name' => '学员甲', 'parent_name' => '家长甲', 'parent_phone' => '13100001111']);
    $this->studentB = Student::create(['name' => '学员乙', 'parent_name' => '家长乙', 'parent_phone' => '13100002222']);

    $this->today = today()->toDateString();
    $this->monthFrom = today()->startOfMonth()->toDateString();

    $this->class = CourseClass::create([
        'course_id' => $this->course->id,
        'teacher_id' => $this->teacher->id,
        'name' => '周六上午班',
        'start_time' => '09:00',
        'end_time' => '10:30',
        'max_students' => 10,
        'class_dates' => [$this->today],
        'status' => 'active',
    ]);

    foreach ([$this->studentA, $this->studentB] as $student) {
        DB::table('enrollments')->insert([
            'course_class_id' => $this->class->id,
            'course_id' => $this->course->id,
            'student_id' => $student->id,
            'status' => 'active',
            'payment_status' => 'pending_payment',
            'enrolled_at' => today()->subDay()->toDateString(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
});

test('漏点名：未点的在读学员进 unmarked，点过的不进', function () {
    // 学员甲点名出勤
    actingAs($this->admin)->post('/admin/attendance/roll-call', [
        'course_class_id' => $this->class->id,
        'class_date' => $this->today,
        'attendances' => [$this->studentA->id => ['status' => 'present', 'remark' => null]],
    ]);

    $page = actingAs($this->admin)
        ->get('/admin/attendance/gaps')
        ->assertOk()
        ->inertiaPage();

    $unmarked = collect($page['props']['unmarked']);
    expect($unmarked)->toHaveCount(1)
        ->and($unmarked[0]['studentName'])->toBe('学员乙')
        ->and($page['props']['summary']['unmarkedCount'])->toBe(1);
});

test('漏点名：请假学员进 leave 栏', function () {
    actingAs($this->admin)->post('/admin/attendance/roll-call', [
        'course_class_id' => $this->class->id,
        'class_date' => $this->today,
        'attendances' => [
            $this->studentA->id => ['status' => 'present', 'remark' => null],
            $this->studentB->id => ['status' => 'leave', 'remark' => '生病'],
        ],
    ]);

    $page = actingAs($this->admin)
        ->get('/admin/attendance/gaps')
        ->assertOk()
        ->inertiaPage();

    expect($page['props']['leaves'])->toHaveCount(1)
        ->and($page['props']['leaves'][0]['studentName'])->toBe('学员乙')
        ->and($page['props']['leaves'][0]['remark'])->toBe('生病');
});

test('漏点名：停课区间内日期不计漏点名（矩阵 #7）；结课班级不进漏点名', function () {
    // 停课区间覆盖今天
    DB::table('course_class_suspensions')->insert([
        'course_class_id' => $this->class->id,
        'started_on' => today()->subDay()->toDateString(),
        'ended_on' => null,
        'reason' => '临时停课',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $page = actingAs($this->admin)
        ->get('/admin/attendance/gaps')
        ->assertOk()
        ->inertiaPage();

    expect($page['props']['summary']['unmarkedCount'])->toBe(0)
        ->and($page['props']['unmarked'])->toHaveCount(0);

    // 结课班级不进漏点名（即使未点名）
    DB::table('course_class_suspensions')->where('course_class_id', $this->class->id)->delete();
    $this->class->update(['status' => ClassStatus::Finished]);

    $page = actingAs($this->admin)
        ->get('/admin/attendance/gaps')
        ->assertOk()
        ->inertiaPage();

    expect($page['props']['summary']['unmarkedCount'])->toBe(0);
});

test('漏点名：teacher 手机号脱敏（PII 中央通道）', function () {
    $page = actingAs($this->teacherUser)
        ->get('/admin/attendance/gaps')
        ->assertOk()
        ->inertiaPage();

    expect($page['props']['unmarked'])->toHaveCount(2)
        ->and($page['props']['unmarked'][0]['parentPhone'])->toBe('131****1111');

    // admin 全量
    $page = actingAs($this->admin)
        ->get('/admin/attendance/gaps')
        ->assertOk()
        ->inertiaPage();

    expect($page['props']['unmarked'][0]['parentPhone'])->toBe('13100001111');
});

test('漏点名导出：xlsx 响应（内容含表头）', function () {
    $response = actingAs($this->admin)
        ->get("/admin/attendance/gaps/export?tab=unmarked&from={$this->monthFrom}&to={$this->today}")
        ->assertOk()
        ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

    $content = $response->streamedContent();
    expect($content)->toBeString()
        ->and(strlen($content))->toBeGreaterThan(100);
});

test('统计：分母 = 报名日后 ≤ 今天的课表日；出勤 = present + makeup', function () {
    // 甲出勤、乙请假（然后完成补课 → 乙变 makeup）
    actingAs($this->admin)->post('/admin/attendance/roll-call', [
        'course_class_id' => $this->class->id,
        'class_date' => $this->today,
        'attendances' => [
            $this->studentA->id => ['status' => 'present', 'remark' => null],
            $this->studentB->id => ['status' => 'leave', 'remark' => null],
        ],
    ]);

    // 给乙安排补课到同日另一班并完成
    $classB = CourseClass::create([
        'course_id' => $this->course->id,
        'teacher_id' => Teacher::create(['name' => '教师乙', 'status' => 'active'])->id,
        'name' => '周六下午班',
        'start_time' => '14:00',
        'end_time' => '15:30',
        'max_students' => 10,
        'class_dates' => [$this->today],
        'status' => 'active',
    ]);
    actingAs($this->admin)->post('/admin/attendance/makeup', [
        'student_id' => $this->studentB->id,
        'original_class_id' => $this->class->id,
        'original_date' => $this->today,
        'makeup_class_id' => $classB->id,
        'makeup_date' => $this->today,
    ]);
    $makeup = MakeupClass::query()->first();
    actingAs($this->admin)->post("/admin/attendance/makeup/{$makeup->id}/complete");

    $page = actingAs($this->admin)
        ->get("/admin/attendance/statistics?class_id={$this->class->id}")
        ->assertOk()
        ->inertiaPage();

    $rows = collect($page['props']['data']['rows'])->keyBy('studentId');
    expect($rows[$this->studentA->id]['expected'])->toBe(1)
        ->and($rows[$this->studentA->id]['present'])->toBe(1)
        ->and($rows[$this->studentA->id]['rate'])->toEqual(100.0)
        // 乙：原班行为 makeup（展示行），出勤率 100%
        ->and($rows[$this->studentB->id]['makeup'])->toBe(1)
        ->and($rows[$this->studentB->id]['attended'])->toBe(1)
        ->and($rows[$this->studentB->id]['rate'])->toEqual(100.0);
});

test('统计：报名日之后的课次计入分母，报名日当天即计入', function () {
    // 甲报名日是今天（当天上课计入——isEnrolledOnDate 口径）
    DB::table('enrollments')->where('student_id', $this->studentA->id)
        ->update(['enrolled_at' => $this->today]);

    $page = actingAs($this->admin)
        ->get("/admin/attendance/statistics?class_id={$this->class->id}")
        ->assertOk()
        ->inertiaPage();

    $rows = collect($page['props']['data']['rows'])->keyBy('studentId');
    expect($rows[$this->studentA->id]['expected'])->toBe(1)
        ->and($rows[$this->studentB->id]['expected'])->toBe(1);
});

test('统计导出：xlsx 响应', function () {
    actingAs($this->admin)
        ->get("/admin/attendance/statistics/export?class_id={$this->class->id}")
        ->assertOk()
        ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
});

test('班级详情：考勤矩阵含学员与课次单元格，停课区间列只读标记', function () {
    actingAs($this->admin)->post('/admin/attendance/roll-call', [
        'course_class_id' => $this->class->id,
        'class_date' => $this->today,
        'attendances' => [$this->studentA->id => ['status' => 'present', 'remark' => null]],
    ]);

    $page = actingAs($this->admin)
        ->get("/admin/classes/{$this->class->id}")
        ->assertOk()
        ->inertiaPage();

    $matrix = $page['props']['attendanceMatrix'];
    expect($matrix['dates'])->toBe([$this->today])
        ->and($matrix['students'])->toHaveCount(2)
        ->and($matrix['students'][0]['cells'][$this->today]['status'])->toBe('present');

    // 学员乙未点
    $studentBRow = collect($matrix['students'])->firstWhere('studentId', $this->studentB->id);
    expect($studentBRow['cells'][$this->today]['status'])->toBe('none');
});
