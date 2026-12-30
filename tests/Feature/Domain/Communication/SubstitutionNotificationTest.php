<?php

use App\Domain\Access\Data\UserRole;
use App\Domain\Catalog\Models\Course;
use App\Domain\Communication\Data\NotificationType;
use App\Domain\Communication\Models\Notification;
use App\Domain\Faculty\Models\Teacher;
use App\Domain\Scheduling\Models\CourseClass;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

/**
 * 代课站内通知（老仓 ClassSubstitutionService::notifyTeachers 移植，
 * Phase 6 Communication 预留点收口）。
 */
test('安排代课后原任课与代课教师各收到一条站内通知', function () {
    $admin = User::factory()->role(UserRole::Admin)->create();
    $originalUser = User::factory()->role(UserRole::Teacher)->create();
    $substituteUser = User::factory()->role(UserRole::Teacher)->create();

    $course = Course::create(['name' => '通知课程', 'is_enrollable' => true]);
    $original = Teacher::create(['name' => '原任课教师', 'status' => 'active']);
    Teacher::query()->whereKey($original->id)->update(['user_id' => $originalUser->id]);
    $substitute = Teacher::create(['name' => '代课教师', 'status' => 'active']);
    Teacher::query()->whereKey($substitute->id)->update(['user_id' => $substituteUser->id]);

    $class = CourseClass::create([
        'course_id' => $course->id,
        'teacher_id' => $original->id,
        'name' => '通知班',
        'start_time' => '09:00',
        'end_time' => '10:30',
        'max_students' => 10,
        'class_dates' => [today()->toDateString()],
        'status' => 'active',
    ]);

    actingAs($admin)
        ->post("/admin/classes/{$class->id}/substitutions", [
            'class_date' => today()->toDateString(),
            'substitute_teacher_id' => $substitute->id,
        ])
        ->assertRedirect();

    $originalNotice = Notification::query()
        ->where('user_id', $originalUser->id)
        ->where('type', NotificationType::System->value)
        ->first();

    $substituteNotice = Notification::query()
        ->where('user_id', $substituteUser->id)
        ->first();

    expect($originalNotice)->not->toBeNull()
        ->and($originalNotice->title)->toBe("代课安排：{$class->name}")
        ->and($originalNotice->content)->toContain('代课教师')
        ->and($originalNotice->link)->toBe("/admin/classes/{$class->id}")
        ->and($substituteNotice)->not->toBeNull()
        // 无关联账号的教师不产生通知（本用例两位教师均有关联）
        ->and(Notification::query()->count())->toBe(2);
});
