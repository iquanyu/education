<?php

namespace App\Domain\Attendance\Query;

use App\Domain\Attendance\Models\MakeupClass;
use App\Domain\Scheduling\Data\ClassStatus;
use App\Domain\Scheduling\Models\CourseClass;
use Illuminate\Support\Carbon;

/**
 * 可选补入班读侧（老仓 availableMakeupClasses 移植）。
 */
class MakeupTargetQuery
{
    /**
     * 同课程、开课中、课表含该日的其他班级，附余位。
     *
     * @return array<int, array<string, mixed>>
     */
    public function availableFor(CourseClass $originalClass, string $date): array
    {
        $classes = CourseClass::query()
            ->where('course_id', $originalClass->course_id)
            ->where('id', '!=', $originalClass->id)
            ->where('status', ClassStatus::Active)
            ->with('teacher:id,name', 'classroom:id,name')
            ->orderBy('name')
            ->get();

        $rows = [];

        foreach ($classes as $class) {
            if (! in_array($date, $class->class_dates ?? [], true)) {
                continue;
            }

            $rows[] = [
                'classId' => $class->id,
                'className' => $class->name,
                'teacherName' => $class->teacher?->name,
                'classroomName' => $class->classroom?->name,
                'startTime' => $class->start_time,
                'endTime' => $class->end_time,
                'availableSpots' => $class->max_students > 0
                    ? max(0, $class->max_students - $class->activeEnrollmentCount())
                    : null,
            ];
        }

        return $rows;
    }

    /**
     * 某班某日的补课提示（点名页名单增强，切片 3 接入）。
     *
     * 原班视角：本班流出（pending：待补；completed：已补）；
     * 补入班视角：外班学员补入本班当日（访客行）。
     *
     * @return array<string, mixed>
     */
    public function hintsForClassDate(CourseClass $class, string $date): array
    {
        // 本班流出的补课
        $outgoing = MakeupClass::query()
            ->where('original_class_id', $class->id)
            ->onOriginalDate(Carbon::parse($date))
            ->with('makeupClass:id,name', 'student:id,name')
            ->get();

        // 补入本班当日的访客
        $incoming = MakeupClass::query()
            ->where('makeup_class_id', $class->id)
            ->onMakeupDate(Carbon::parse($date))
            ->with('originalClass:id,name', 'student:id,name')
            ->get();

        return [
            'pending' => $outgoing
                ->filter(fn (MakeupClass $m) => $m->status->value === 'pending')
                ->values()
                ->map(fn (MakeupClass $m) => [
                    'studentId' => $m->student_id,
                    'studentName' => $m->student->name,
                    'targetClassName' => $m->makeupClass?->name,
                    'makeupId' => $m->id,
                ])
                ->all(),
            'completed' => $outgoing
                ->filter(fn (MakeupClass $m) => $m->status->value === 'completed')
                ->values()
                ->map(fn (MakeupClass $m) => [
                    'studentId' => $m->student_id,
                    'studentName' => $m->student->name,
                    'targetClassName' => $m->makeupClass?->name,
                    'makeupId' => $m->id,
                ])
                ->all(),
            'visitors' => $incoming
                ->filter(fn (MakeupClass $m) => $m->status->value === 'completed')
                ->values()
                ->map(fn (MakeupClass $m) => [
                    'studentId' => $m->student_id,
                    'studentName' => $m->student->name,
                    'sourceClassName' => $m->originalClass?->name,
                ])
                ->all(),
        ];
    }
}
