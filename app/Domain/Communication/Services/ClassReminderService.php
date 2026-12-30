<?php

namespace App\Domain\Communication\Services;

use App\Domain\Catalog\Data\CourseStatus;
use App\Domain\Communication\Data\NotificationType;
use App\Domain\Communication\Models\Notification;
use App\Domain\Scheduling\Data\ClassStatus;
use App\Domain\Scheduling\Models\CourseClass;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * 课前提醒服务（老仓 SendClassRemindersCommand 移植，站内信口径——无微信外发）。
 *
 * 明日有课提醒 + 当日 2 小时内开课提醒；content 内嵌去重标记幂等。
 */
class ClassReminderService
{
    public function __construct(protected NotificationService $notifications) {}

    /**
     * 扫描全部在读班级，发送到期的课前提醒（幂等，可重复执行）。
     */
    public function sendDueReminders(?CarbonInterface $now = null): int
    {
        $now ??= Carbon::now();
        $tomorrow = $now->copy()->addDay()->toDateString();
        $today = $now->toDateString();
        $sent = 0;

        $classes = CourseClass::query()
            ->with('teacher:id,user_id,name')
            ->where('status', ClassStatus::Active->value)
            ->whereHas('course', fn ($query) => $query->where('status', '!=', CourseStatus::Finished->value))
            ->whereNotNull('teacher_id')
            ->get(['id', 'name', 'teacher_id', 'start_time', 'class_dates']);

        foreach ($classes as $class) {
            $teacherUserId = $class->teacher?->user_id;
            if (! $teacherUserId) {
                continue;
            }

            $dates = $class->class_dates ?? [];
            $startTime = substr((string) $class->start_time, 0, 5);

            if (in_array($tomorrow, $dates, true)) {
                $sent += $this->sendOnce(
                    (int) $teacherUserId,
                    $class,
                    $tomorrow,
                    'day',
                    "明日上课提醒：{$class->name}",
                    "明天 {$startTime} 有课「{$class->name}」，请提前准备并记得考勤。",
                );
            }

            if (! in_array($today, $dates, true)) {
                continue;
            }

            $classStart = Carbon::parse("{$today} {$startTime}:00");

            if ($classStart->lessThanOrEqualTo($now) || $classStart->greaterThan($now->copy()->addHours(2))) {
                continue;
            }

            $sent += $this->sendOnce(
                (int) $teacherUserId,
                $class,
                $today,
                'soon',
                "即将上课：{$class->name}",
                "今日 {$startTime} 有课「{$class->name}」，请准时开课并完成考勤。",
            );
        }

        return $sent;
    }

    /**
     * 幂等发送一条课前提醒：content 内嵌 [class-reminder:class:date:window]
     * 标记，同标记已存在则跳过（老仓 notifyOnce 移植）。
     */
    protected function sendOnce(int $userId, CourseClass $class, string $date, string $window, string $title, string $content): int
    {
        $marker = "[class-reminder:{$class->id}:{$date}:{$window}]";

        $exists = Notification::query()
            ->where('user_id', $userId)
            ->where('type', NotificationType::ClassSession->value)
            ->where('content', 'like', "%{$marker}%")
            ->exists();

        if ($exists) {
            return 0;
        }

        $this->notifications->send(
            $userId,
            $title,
            "{$content}\n{$marker}",
            NotificationType::ClassSession,
            "/admin/classes/{$class->id}",
            $class,
        );

        return 1;
    }
}
