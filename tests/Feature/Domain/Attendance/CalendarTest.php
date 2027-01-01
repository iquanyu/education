<?php

use App\Domain\Access\Data\UserRole;
use App\Domain\Catalog\Models\Course;
use App\Domain\Faculty\Models\Teacher;
use App\Domain\Scheduling\Data\ClassStatus;
use App\Domain\Scheduling\Models\CourseClass;
use App\Domain\Student\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

beforeEach(function () {
    // 冻结到月中：测试大量用 today()->subDays(2/5) 构造历史课次，
    // 真实时钟在月初跑会让历史日期落进上月、日历查不到（月初不稳定）
    Carbon::setTestNow('2026-11-15 09:00:00');

    $this->admin = User::factory()->role(UserRole::Admin)->create();
    $this->teacherUser = User::factory()->role(UserRole::Teacher)->create();

    $this->course = Course::create(['name' => '围棋启蒙', 'is_enrollable' => true]);
    $this->teacher = Teacher::create(['name' => '授课教师', 'status' => 'active']);
    Teacher::query()->whereKey($this->teacher->id)->update(['user_id' => $this->teacherUser->id]);

    $this->student = Student::create([
        'name' => '学员甲',
        'parent_name' => '家长甲',
        'parent_phone' => '13100001111',
    ]);

    $this->month = today()->format('Y-m');
    $this->today = today()->toDateString();
});

function makeClass(array $overrides = []): CourseClass
{
    return CourseClass::create(array_merge([
        'course_id' => test()->course->id,
        'teacher_id' => test()->teacher->id,
        'name' => '周六上午班',
        'start_time' => '09:00',
        'end_time' => '10:30',
        'max_students' => 10,
        'class_dates' => [test()->today],
        'status' => 'active',
    ], $overrides));
}

function enrollStudent(CourseClass $class, Student $student, ?string $enrolledAt = null): void
{
    DB::table('enrollments')->insert([
        'course_class_id' => $class->id,
        'course_id' => $class->course_id,
        'student_id' => $student->id,
        'status' => 'active',
        'payment_status' => 'pending_payment',
        'enrolled_at' => $enrolledAt ?? today()->subDay()->toDateString(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

function calendarPage(): array
{
    $page = actingAs(test()->admin)
        ->get('/admin/attendance')
        ->assertOk()
        ->inertiaPage();

    return $page['props']['calendar'];
}

test('日历：今天有课且未点名 → needs_attendance', function () {
    $class = makeClass();
    enrollStudent($class, $this->student);

    $calendar = calendarPage();
    $entry = $calendar[$this->today][0];

    expect($entry['classId'])->toBe($class->id)
        ->and($entry['needsAttendance'])->toBeTrue()
        ->and($entry['hasAttendance'])->toBeFalse()
        ->and($entry['suspended'])->toBeFalse()
        ->and($entry['markedCount'])->toBe(0)
        ->and($entry['studentCount'])->toBe(1);
});

test('日历：全部在籍学员已点 → has_attendance，needs 翻转', function () {
    $class = makeClass();
    enrollStudent($class, $this->student);

    actingAs($this->admin)->post('/admin/attendance/roll-call', [
        'course_class_id' => $class->id,
        'class_date' => $this->today,
        'attendances' => [
            $this->student->id => ['status' => 'present', 'remark' => null],
        ],
    ])->assertRedirect();

    $calendar = calendarPage();
    $entry = $calendar[$this->today][0];

    expect($entry['hasAttendance'])->toBeTrue()
        ->and($entry['needsAttendance'])->toBeFalse();
});

test('日历：停课区间内课次只读显示、不计待点名（矩阵清单 #7）', function () {
    $class = makeClass();
    enrollStudent($class, $this->student);

    // 停课区间覆盖今天（从昨天开始，尚未复课）
    DB::table('course_class_suspensions')->insert([
        'course_class_id' => $class->id,
        'started_on' => today()->subDay()->toDateString(),
        'ended_on' => null,
        'reason' => '临时停课',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $calendar = calendarPage();
    $entry = $calendar[$this->today][0];

    // 区间内：只读上色 + 不计待点名
    expect($entry['suspended'])->toBeTrue()
        ->and($entry['needsAttendance'])->toBeFalse();
});

test('日历：复课后历史停课区间内日期仍标只读，区间外恢复待点名', function () {
    $class = makeClass(['class_dates' => [
        today()->subDays(2)->toDateString(), // 区间内（已过去）
        $this->today, // 区间外（复课后）
    ]]);
    enrollStudent($class, $this->student);

    // 已关闭的历史区间：三天前停课，两天前复课
    DB::table('course_class_suspensions')->insert([
        'course_class_id' => $class->id,
        'started_on' => today()->subDays(3)->toDateString(),
        'ended_on' => today()->subDays(2)->toDateString(),
        'reason' => '教师培训',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $calendar = calendarPage();

    // 两天前在区间 [3天前, 2天前] 内 → 只读
    $inRange = $calendar[today()->subDays(2)->toDateString()][0];
    expect($inRange['suspended'])->toBeTrue()
        ->and($inRange['needsAttendance'])->toBeFalse();

    // 今天在区间外 → 待点名
    $todayEntry = $calendar[$this->today][0];
    expect($todayEntry['suspended'])->toBeFalse()
        ->and($todayEntry['needsAttendance'])->toBeTrue();
});

test('日历：结课班级历史仍上日历且不待点名（含 finished 报名）', function () {
    $class = makeClass(['status' => ClassStatus::Finished]);
    // finished 报名也计入应点/已点分母（finished-history 口径）
    DB::table('enrollments')->insert([
        'course_class_id' => $class->id,
        'course_id' => $this->course->id,
        'student_id' => $this->student->id,
        'status' => 'finished',
        'payment_status' => 'paid',
        'enrolled_at' => today()->subDay()->toDateString(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $calendar = calendarPage();
    $entry = $calendar[$this->today][0];

    expect($entry['finished'])->toBeTrue()
        ->and($entry['needsAttendance'])->toBeFalse()
        ->and($entry['studentCount'])->toBe(1);
});

test('日历：报名日之前的课次不计入应点人数', function () {
    $class = makeClass(['class_dates' => [
        today()->subDays(5)->toDateString(),
        $this->today,
    ]]);
    // 三天前才报名：五天前的课次不在籍
    enrollStudent($class, $this->student, today()->subDays(3)->toDateString());

    $calendar = calendarPage();
    $oldEntry = $calendar[today()->subDays(5)->toDateString()][0];
    $todayEntry = $calendar[$this->today][0];

    expect($oldEntry['studentCount'])->toBe(0)
        ->and($oldEntry['needsAttendance'])->toBeFalse()
        ->and($todayEntry['studentCount'])->toBe(1)
        ->and($todayEntry['needsAttendance'])->toBeTrue();
});

test('日历：teacher 只见本班；无任教档案为空', function () {
    $myClass = makeClass(['name' => '我的班']);
    makeClass([
        'name' => '别人的班',
        'teacher_id' => Teacher::create(['name' => '别的教师', 'status' => 'active'])->id,
    ]);

    $page = actingAs($this->teacherUser)
        ->get('/admin/attendance')
        ->assertOk()
        ->inertiaPage();

    $entries = collect($page['props']['calendar'][$this->today] ?? []);
    expect($entries)->toHaveCount(1)
        ->and($entries[0]['className'])->toBe('我的班');

    // 无任教档案的教师
    $noClass = User::factory()->role(UserRole::Teacher)->create();
    $page = actingAs($noClass)
        ->get('/admin/attendance')
        ->assertOk()
        ->inertiaPage();

    expect($page['props']['calendar'])->toBe([]);
});

test('day-classes：返回当日班级条目', function () {
    $class = makeClass();
    enrollStudent($class, $this->student);

    actingAs($this->admin)
        ->get("/admin/attendance/day-classes?date={$this->today}")
        ->assertOk()
        ->assertJsonPath('classes.0.classId', $class->id)
        ->assertJsonPath('classes.0.needsAttendance', true);
});

afterEach(function () {
    Carbon::setTestNow();
});
