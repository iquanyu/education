<?php

namespace App\Domain\Scheduling\Services;

use App\Domain\Scheduling\Data\ClassStatus;
use App\Domain\Scheduling\Models\CourseClass;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * 排课冲突校验（老仓 ScheduleConflictService 移植）。
 *
 * 同教师/同教室在重叠日期 + 重叠时段 = 冲突；只对 active 班级生效
 * （停课/结课班级不占时段，矩阵 §2 班级行）。
 */
class ScheduleConflictService
{
    public function __construct(
        protected ScheduleService $schedule,
    ) {}

    /**
     * @param  list<string>  $dates
     * @return list<array{type: string, class_id: int, class_name: string, date: string, message: string}>
     */
    public function findConflicts(
        ?int $teacherId,
        ?int $classroomId,
        ?string $startTime,
        ?string $endTime,
        ?array $dates,
        ?int $excludeClassId = null,
    ): array {
        if ($dates === null || $dates === []) {
            return [];
        }

        $start = $this->normalizeTime($startTime);
        $end = $this->normalizeTime($endTime);

        if ($start === null || $end === null) {
            return [];
        }

        if (! $teacherId && ! $classroomId) {
            return [];
        }

        $sortedDates = $this->schedule->normalizeDates($dates);

        if ($sortedDates === []) {
            return [];
        }

        $windowStart = $sortedDates[0];
        $windowEnd = $sortedDates[array_key_last($sortedDates)];

        $candidates = CourseClass::query()
            ->where('status', ClassStatus::Active)
            ->when($excludeClassId, fn ($q) => $q->whereKeyNot($excludeClassId))
            ->where(function ($q) use ($teacherId, $classroomId) {
                if ($teacherId) {
                    $q->orWhere('teacher_id', $teacherId);
                }
                if ($classroomId) {
                    $q->orWhere('classroom_id', $classroomId);
                }
            })
            ->get(['id', 'name', 'teacher_id', 'classroom_id', 'start_time', 'end_time', 'class_dates']);

        $conflicts = [];
        $dateSet = array_flip($this->schedule->normalizeDates($dates));

        foreach ($candidates as $other) {
            // 日期窗口软剪枝（避开全量日期展开）
            $otherDates = $other->class_dates ?? [];
            if ($otherDates === []) {
                continue;
            }

            $overlapDates = array_values(array_filter(
                $otherDates,
                fn (string $date) => isset($dateSet[$date])
                    && $date >= $windowStart
                    && $date <= $windowEnd,
            ));

            if ($overlapDates === []) {
                continue;
            }

            $otherStart = $this->normalizeTime($other->start_time);
            $otherEnd = $this->normalizeTime($other->end_time);

            if ($otherStart === null || $otherEnd === null || ! $this->timesOverlap($start, $end, $otherStart, $otherEnd)) {
                continue;
            }

            foreach ($overlapDates as $date) {
                if ($teacherId && (int) $other->teacher_id === $teacherId) {
                    $conflicts[] = [
                        'type' => 'teacher',
                        'class_id' => $other->id,
                        'class_name' => $other->name,
                        'date' => $date,
                        'message' => "教师在 {$date} 与班级「{$other->name}」时段冲突",
                    ];
                }

                if ($classroomId && (int) $other->classroom_id === $classroomId) {
                    $conflicts[] = [
                        'type' => 'classroom',
                        'class_id' => $other->id,
                        'class_name' => $other->name,
                        'date' => $date,
                        'message' => "教室在 {$date} 与班级「{$other->name}」时段冲突",
                    ];
                }
            }
        }

        return $conflicts;
    }

    /**
     * 建班/改班入口断言：有冲突抛验证异常。
     *
     * @param  array<string, mixed>  $validated
     * @param  list<string>  $dates
     */
    public function assertNoConflicts(array $validated, array $dates, ?int $excludeClassId = null): void
    {
        $conflicts = $this->findConflicts(
            isset($validated['teacher_id']) ? (int) $validated['teacher_id'] : null,
            isset($validated['classroom_id']) ? (int) $validated['classroom_id'] : null,
            $validated['start_time'] ?? null,
            $validated['end_time'] ?? null,
            $dates,
            $excludeClassId,
        );

        if ($conflicts === []) {
            return;
        }

        $messages = Collection::make($conflicts)
            ->pluck('message')
            ->unique()
            ->take(5)
            ->implode('；');

        throw ValidationException::withMessages([
            'class_dates' => $messages,
        ]);
    }

    protected function normalizeTime(mixed $time): ?string
    {
        if ($time === null || $time === '') {
            return null;
        }

        return substr((string) $time, 0, 5);
    }

    protected function timesOverlap(string $startA, string $endA, string $startB, string $endB): bool
    {
        return $startA < $endB && $startB < $endA;
    }
}
