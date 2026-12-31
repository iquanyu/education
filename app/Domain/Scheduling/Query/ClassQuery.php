<?php

namespace App\Domain\Scheduling\Query;

use App\Domain\Scheduling\Data\ClassStatus;
use App\Domain\Scheduling\Models\ClassSubstitution;
use App\Domain\Scheduling\Models\CourseClass;
use App\Domain\Scheduling\Models\CourseClassSuspension;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;

/**
 * 班级列表读侧（DTO 投影）。
 */
class ClassQuery
{
    /**
     * @return LengthAwarePaginator<int, ClassListDto>
     */
    public function paginate(Request $request): LengthAwarePaginator
    {
        $query = CourseClass::query()
            ->with(['course:id,name', 'teacher:id,name', 'classroom:id,name']);

        if ($search = trim((string) $request->input('search'))) {
            $query->where(fn ($q) => $q
                ->where('name', 'like', "%{$search}%")
                ->orWhereHas('course', fn ($c) => $c->where('name', 'like', "%{$search}%")));
        }

        if ($status = $request->input('status')) {
            $query->where('status', $status);
        }

        if ($courseId = $request->input('course_id')) {
            $query->where('course_id', $courseId);
        }

        return $query
            ->orderByDesc('id')
            ->paginate((int) $request->input('per_page', 15))
            ->through(fn (CourseClass $class) => ClassListDto::from($class));
    }

    /**
     * 班级详情（班级页头部）。
     */
    public function detail(CourseClass $class): ClassListDto
    {
        return ClassListDto::from(
            $class->load(['course:id,name', 'teacher:id,name', 'classroom:id,name']),
        );
    }

    /**
     * 转班目标候选（开课中班级，排除自身）。
     *
     * @return list<array{value: int, label: string, courseId: int, courseName: string}>
     */
    public function transferTargets(int $excludeClassId): array
    {
        $targets = CourseClass::query()
            ->where('status', ClassStatus::Active)
            ->whereKeyNot($excludeClassId)
            ->with('course:id,name')
            ->orderBy('name')
            ->limit(100)
            ->get()
            ->map(fn (CourseClass $class) => [
                'value' => $class->id,
                'label' => $class->name,
                'courseId' => $class->course_id,
                'courseName' => $class->course->name,
            ])
            ->all();

        return array_values($targets);
    }

    /**
     * 停课历史（倒序，含进行中的开放区间）。
     *
     * @return list<array{id: int, startedOn: string, endedOn: string|null, reason: string|null, suspendedByName: string|null, resumedByName: string|null}>
     */
    public function suspensions(CourseClass $class): array
    {
        $rows = $class->suspensions()
            ->with(['suspender:id,name', 'resumer:id,name'])
            ->orderByDesc('started_on')
            ->orderByDesc('id')
            ->get();

        $items = $rows->map(fn (CourseClassSuspension $s) => [
            'id' => $s->id,
            'startedOn' => $s->started_on->toDateString(),
            'endedOn' => $s->ended_on?->toDateString(),
            'reason' => $s->reason,
            'suspendedByName' => $s->suspender?->name,
            'resumedByName' => $s->resumer?->name,
        ])->all();

        return array_values($items);
    }

    /**
     * 某日期的实际授课人（有代课记录取代课教师，否则班级任课教师）。
     */
    public function teacherForDate(CourseClass $class, string $date): ?int
    {
        $substitution = ClassSubstitution::query()
            ->where('course_class_id', $class->id)
            ->onDate($date)
            ->first();

        return $substitution !== null
            ? (int) $substitution->substitute_teacher_id
            : ($class->teacher_id !== null ? (int) $class->teacher_id : null);
    }

    /**
     * 班级代课记录（班级详情展示，倒序）。
     *
     * @return list<array{id: int, classDate: string, originalTeacherName: string|null, substituteTeacherName: string|null, note: string|null, createdByName: string|null}>
     */
    public function substitutions(CourseClass $class): array
    {
        $rows = ClassSubstitution::query()
            ->where('course_class_id', $class->id)
            ->with(['originalTeacher:id,name', 'substituteTeacher:id,name', 'creator:id,name'])
            ->orderByDesc('class_date')
            ->get();

        $items = $rows->map(fn (ClassSubstitution $s) => [
            'id' => $s->id,
            'classDate' => $s->class_date->toDateString(),
            'originalTeacherName' => $s->originalTeacher?->name,
            'substituteTeacherName' => $s->substituteTeacher?->name,
            'note' => $s->note,
            'createdByName' => $s->creator?->name,
        ])->all();

        return array_values($items);
    }
}

/**
 * 班级列表行 DTO。
 */
class ClassListDto
{
    public function __construct(
        public int $id,
        public int $courseId,
        public string $courseName,
        public string $name,
        public ?int $teacherId,
        public ?string $teacherName,
        public ?int $classroomId,
        public ?string $classroomName,
        public string $startTime,
        public string $endTime,
        public int $maxStudents,
        public int $activeStudents,
        public int $lessonsCount,
        public ?string $firstDate,
        public ?string $lastDate,
        public string $status,
    ) {}

    public static function from(CourseClass $class): self
    {
        $dates = $class->class_dates ?? [];

        return new self(
            id: $class->id,
            courseId: $class->course_id,
            courseName: $class->course->name ?? '-',
            name: $class->name,
            teacherId: $class->teacher_id,
            teacherName: $class->teacher?->name,
            classroomId: $class->classroom_id,
            classroomName: $class->classroom?->name,
            startTime: substr($class->start_time, 0, 5),
            endTime: substr($class->end_time, 0, 5),
            maxStudents: (int) $class->max_students,
            activeStudents: $class->activeEnrollmentCount(),
            lessonsCount: count($dates),
            firstDate: $dates[0] ?? null,
            lastDate: $dates !== [] ? $dates[array_key_last($dates)] : null,
            status: $class->status->value,
        );
    }
}
