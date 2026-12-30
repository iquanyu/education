<?php

use App\Domain\Access\Data\UserRole;
use App\Domain\Catalog\Data\CourseStatus;
use App\Domain\Catalog\Models\Course;
use App\Domain\Communication\Data\NotificationType;
use App\Domain\Communication\Models\Notification;
use App\Domain\Faculty\Models\Teacher;
use App\Domain\Scheduling\Models\CourseClass;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;

uses(RefreshDatabase::class);

/**
 * 课前提醒命令（老仓 ClassReminderCommandTest 3 用例移植，站内信口径）。
 */
function reminderTeacher(): array
{
    $teacherUser = User::factory()->role(UserRole::Teacher)->create();
    $teacher = Teacher::create(['name' => '提醒教师', 'status' => 'active']);
    Teacher::query()->whereKey($teacher->id)->update(['user_id' => $teacherUser->id]);

    return [$teacherUser, $teacher];
}

test('课前提醒：明日有课提醒教师一次且幂等', function () {
    Carbon::setTestNow('2026-10-23 10:00:00');

    [$teacherUser, $teacher] = reminderTeacher();

    CourseClass::create([
        'course_id' => Course::create(['name' => '提醒课程', 'is_enrollable' => true])->id,
        'teacher_id' => $teacher->id,
        'name' => '提醒班',
        'start_time' => '09:00',
        'end_time' => '10:00',
        'max_students' => 10,
        'class_dates' => ['2026-10-24'],
        'status' => 'active',
    ]);

    $this->artisan('classes:send-reminders')->assertSuccessful();

    $count = fn () => Notification::query()
        ->where('user_id', $teacherUser->id)
        ->where('type', NotificationType::ClassSession->value)
        ->count();

    expect($count())->toBe(1);

    // 幂等：再跑一遍不重复
    $this->artisan('classes:send-reminders')->assertSuccessful();
    expect($count())->toBe(1);

    Carbon::setTestNow();
});

test('课前提醒：当日 2 小时内开课触发即将上课提醒', function () {
    Carbon::setTestNow('2026-10-23 08:30:00');

    [$teacherUser, $teacher] = reminderTeacher();

    CourseClass::create([
        'course_id' => Course::create(['name' => '提醒课程', 'is_enrollable' => true])->id,
        'teacher_id' => $teacher->id,
        'name' => '提醒班',
        'start_time' => '09:30',
        'end_time' => '10:30',
        'max_students' => 10,
        'class_dates' => ['2026-10-23'],
        'status' => 'active',
    ]);

    $this->artisan('classes:send-reminders')->assertSuccessful();

    expect(
        Notification::query()
            ->where('user_id', $teacherUser->id)
            ->where('title', 'like', '即将上课%')
            ->count(),
    )->toBe(1);

    Carbon::setTestNow();
});

test('课前提醒：已结课课程的班级不提醒', function () {
    Carbon::setTestNow('2026-10-23 10:00:00');

    [$teacherUser, $teacher] = reminderTeacher();

    $course = Course::create(['name' => '已结课课程', 'is_enrollable' => false]);
    $course->forceFill(['status' => CourseStatus::Finished->value])->save();

    CourseClass::create([
        'course_id' => $course->id,
        'teacher_id' => $teacher->id,
        'name' => '结课班',
        'start_time' => '09:00',
        'end_time' => '10:00',
        'max_students' => 10,
        'class_dates' => ['2026-10-24'],
        'status' => 'active',
    ]);

    $this->artisan('classes:send-reminders')->assertSuccessful();

    expect(Notification::query()->where('user_id', $teacherUser->id)->count())->toBe(0);

    Carbon::setTestNow();
});
