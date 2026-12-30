<?php

use App\Domain\Access\Data\UserRole;
use App\Domain\Catalog\Models\Course;
use App\Domain\Directory\Models\Classroom;
use App\Domain\Directory\Models\Community;
use App\Domain\Directory\Models\School;
use App\Domain\Faculty\Models\Teacher;
use App\Domain\Operations\Models\OperationLog;
use App\Domain\Scheduling\Models\CourseClass;
use App\Domain\Student\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->admin = User::factory()->role(UserRole::Admin)->create();
});

/**
 * 回收站（老仓 FeatureOptimizationBatch14Test 3 用例移植）。
 */
test('回收站列出软删学员并可恢复', function () {
    $student = Student::create([
        'name' => '可恢复学员',
        'parent_name' => '家长',
        'parent_phone' => '13100001111',
        'parent_relation' => 'father',
        'source' => 'other',
    ]);
    $student->delete();

    expect(Student::query()->whereKey($student->id)->exists())->toBeFalse()
        ->and(Student::onlyTrashed()->whereKey($student->id)->exists())->toBeTrue();

    actingAs($this->admin)
        ->get('/admin/recycle-bin?type=students')
        ->assertOk()
        ->assertInertia(
            fn (AssertableInertia $page) => $page
                ->component('operations/RecycleBin/Index')
                ->has('items', 1)
                ->where('items.0.name', '可恢复学员')
                ->where('items.0.type', 'students')
                ->where('counts.students', 1),
        );

    actingAs($this->admin)
        ->post('/admin/recycle-bin/restore', [
            'type' => 'students',
            'id' => $student->id,
        ])
        ->assertRedirect();

    expect(Student::query()->whereKey($student->id)->exists())->toBeTrue()
        ->and(Student::onlyTrashed()->whereKey($student->id)->exists())->toBeFalse()
        // 恢复写操作日志
        ->and(
            OperationLog::query()
                ->where('module', OperationLog::MODULE_STUDENT)
                ->where('description', 'like', '%从回收站恢复%')
                ->exists(),
        )->toBeTrue();
});

test('回收站聚合七类软删实体', function () {
    Student::create([
        'name' => '软删学员',
        'parent_name' => '家长',
        'parent_phone' => '13100002222',
        'parent_relation' => 'father',
        'source' => 'other',
    ])->delete();
    Teacher::create(['name' => '软删教师', 'status' => 'active'])->delete();
    Course::create(['name' => '软删课程'])->delete();

    $classCourse = Course::create(['name' => '班级课程']);
    CourseClass::create([
        'course_id' => $classCourse->id,
        'name' => '软删班级',
        'start_time' => '09:00',
        'end_time' => '10:30',
        'max_students' => 10,
        'class_dates' => [today()->toDateString()],
        'status' => 'active',
    ])->delete();
    School::create(['name' => '软删学校'])->delete();
    Community::create(['name' => '软删小区'])->delete();
    Classroom::create(['name' => '软删教室'])->delete();

    actingAs($this->admin)
        ->get('/admin/recycle-bin')
        ->assertOk()
        ->assertInertia(
            fn (AssertableInertia $page) => $page
                ->where('counts.all', 7)
                ->has('items', 7),
        );
});

test('teacher 不可访问回收站', function () {
    $teacher = User::factory()->role(UserRole::Teacher)->create();

    actingAs($teacher)
        ->get('/admin/recycle-bin')
        ->assertForbidden();
});
