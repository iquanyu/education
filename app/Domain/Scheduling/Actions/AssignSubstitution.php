<?php

namespace App\Domain\Scheduling\Actions;

use App\Domain\Communication\Data\NotificationType;
use App\Domain\Communication\Services\NotificationService;
use App\Domain\Faculty\Models\Teacher;
use App\Domain\Scheduling\Models\ClassSubstitution;
use App\Domain\Scheduling\Models\CourseClass;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * 代课动作（老仓 ClassSubstitutionService::assign 移植）。
 *
 * 守卫：班级须已设任课教师；代课教师 ≠ 原任课；日期 ∈ 班级课表；
 * (class, date) updateOrCreate 覆盖更新。
 * 站内通知双教师（Phase 6 Communication 预留点收口）。
 */
class AssignSubstitution
{
    public function __construct(protected NotificationService $notifications) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(CourseClass $class, User $actor, array $data): ClassSubstitution
    {
        $validated = validator($data, [
            'class_date' => ['required', 'date'],
            'substitute_teacher_id' => ['required', 'integer', 'exists:teachers,id'],
            'note' => ['nullable', 'string', 'max:500'],
        ])->validate();

        return DB::transaction(function () use ($class, $actor, $validated): ClassSubstitution {
            $class = CourseClass::query()->lockForUpdate()->findOrFail($class->id);
            $date = Carbon::parse($validated['class_date'])->startOfDay();

            if ($class->teacher_id === null) {
                throw ValidationException::withMessages([
                    'class' => '班级尚未安排任课教师，不能安排代课',
                ]);
            }

            if (! in_array($date->toDateString(), $class->class_dates ?? [], true)) {
                throw ValidationException::withMessages([
                    'class_date' => '该日期不是本班级的上课日',
                ]);
            }

            if ((int) $validated['substitute_teacher_id'] === (int) $class->teacher_id) {
                throw ValidationException::withMessages([
                    'substitute_teacher_id' => '代课教师不能与原任课教师相同',
                ]);
            }

            // class_date 传 Carbon（date cast 同款 'Y-m-d 00:00:00' 序列化，
            // 与存储格式一致才能命中既有行；传 Y-m-d 字符串会查不到导致唯一键冲突）
            $substitution = ClassSubstitution::query()->updateOrCreate(
                [
                    'course_class_id' => $class->id,
                    'class_date' => $date,
                ],
                [
                    'original_teacher_id' => $class->teacher_id,
                    'substitute_teacher_id' => (int) $validated['substitute_teacher_id'],
                    'created_by' => $actor->id,
                    'note' => $validated['note'] ?? null,
                ],
            );

            $this->notifyTeachers($class, $date, (int) $validated['substitute_teacher_id']);

            return $substitution;
        });
    }

    /**
     * 通知原任课与代课教师（老仓 notifyTeachers 移植）。
     */
    protected function notifyTeachers(CourseClass $class, Carbon $date, int $substituteTeacherId): void
    {
        $substitute = Teacher::query()->with('user:id,name')->findOrFail($substituteTeacherId);
        $original = Teacher::query()->with('user:id,name')->findOrFail($class->teacher_id);

        $title = "代课安排：{$class->name}";
        $content = "{$date->toDateString()} 「{$class->name}」由 {$substitute->name} 代课。";

        foreach ([$original->user_id, $substitute->user_id] as $userId) {
            if (! $userId) {
                continue;
            }

            $this->notifications->send(
                (int) $userId,
                $title,
                $content,
                NotificationType::System,
                "/admin/classes/{$class->id}",
                $class,
            );
        }
    }
}
