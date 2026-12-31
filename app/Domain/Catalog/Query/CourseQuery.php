<?php

namespace App\Domain\Catalog\Query;

use App\Domain\Catalog\Data\CourseStatus;
use App\Domain\Catalog\Models\Course;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;

/**
 * 课程列表读侧（DTO 投影）。
 */
class CourseQuery
{
    /**
     * @return LengthAwarePaginator<int, CourseListDto>
     */
    public function paginate(Request $request): LengthAwarePaginator
    {
        $query = Course::query()->withCount('classes');

        if ($search = trim((string) $request->input('search'))) {
            $query->where(fn ($q) => $q
                ->where('name', 'like', "%{$search}%")
                ->orWhere('description', 'like', "%{$search}%"));
        }

        if ($status = $request->input('status')) {
            $query->where('status', $status);
        }

        if ($courseType = $request->input('course_type')) {
            $query->where('course_type', $courseType);
        }

        return $query
            ->orderByDesc('id')
            ->paginate((int) $request->input('per_page', 15))
            ->through(fn (Course $course) => CourseListDto::from($course));
    }

    /**
     * 建班/转入目标下拉：仅目录可见课程（矩阵 #16）。
     *
     * @return array<int, array<string, mixed>>
     */
    public function forSelect(): array
    {
        return Course::query()
            ->where('status', CourseStatus::Active)
            ->where('is_enrollable', true)
            ->orderBy('name')
            ->get()
            ->map(fn (Course $course) => [
                'value' => $course->id,
                'label' => $course->name,
            ])
            ->values()
            ->all();
    }
}

/**
 * 课程列表行 DTO。
 */
class CourseListDto
{
    public function __construct(
        public int $id,
        public string $name,
        public string $courseType,
        public string $courseTypeLabel,
        public string $gradeType,
        public ?string $grade,
        public int $totalLessons,
        public int $lessonDuration,
        public string $lessonPrice,
        public ?string $totalPrice,
        public string $status,
        public bool $isEnrollable,
        public ?string $remark,
        public int $classesCount,
    ) {}

    public static function from(Course $course): self
    {
        return new self(
            id: $course->id,
            name: $course->name,
            courseType: $course->course_type->value,
            courseTypeLabel: $course->course_type->label(),
            gradeType: $course->grade_type->value,
            grade: $course->grade,
            totalLessons: (int) $course->total_lessons,
            lessonDuration: (int) $course->lesson_duration,
            lessonPrice: (string) $course->lesson_price,
            totalPrice: $course->total_price ?? (string) round($course->total_lessons * (float) $course->lesson_price, 2),
            status: $course->status->value,
            isEnrollable: (bool) $course->is_enrollable,
            remark: $course->remark,
            classesCount: $course->classes_count ?? 0,
        );
    }
}
