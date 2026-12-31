<?php

namespace App\Http\Controllers\Admin\Catalog;

use App\Domain\Catalog\Models\Course;
use App\Domain\Catalog\Query\CourseQuery;
use App\Domain\Catalog\Services\CourseService;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CourseController extends Controller
{
    public function __construct(
        protected CourseQuery $query,
        protected CourseService $service,
    ) {}

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', Course::class);

        return Inertia::render('catalog/Index', [
            'courses' => $this->query->paginate($request),
            'filters' => $request->only(['search', 'status', 'course_type']),
        ]);
    }

    /**
     * 课程详情：目录属性 + 班级列表（教师/时段/课表）+ 结课报告（已结课时）。
     */
    public function show(Course $course): Response
    {
        $this->authorize('viewAny', Course::class);

        $course->load([
            'classes.teacher:id,name',
            'finishReport.finishedBy:id,name',
        ]);

        $classes = $course->classes
            ->map(fn ($class) => [
                'id' => $class->id,
                'name' => $class->name,
                'teacher_name' => $class->teacher?->name,
                'time_range' => substr((string) $class->start_time, 0, 5).' - '.substr((string) $class->end_time, 0, 5),
                'class_dates' => $class->class_dates ?? [],
                'status' => $class->status->value,
            ]);

        return Inertia::render('catalog/Show', [
            'course' => [
                ...$course->only(['id', 'name', 'description', 'lesson_price', 'total_lessons', 'total_price', 'status', 'is_enrollable', 'start_date', 'end_date']),
                'classes' => $classes,
                'finished_at' => $course->finished_at?->toDateTimeString(),
                'finished_by_name' => $course->finishReport?->finishedBy?->name,
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('create', Course::class);

        $validated = $request->validate(CourseService::rules(), [], CourseService::attributes());

        $this->service->create($validated);

        return back()->with('toast', ['type' => 'success', 'message' => '课程创建成功']);
    }

    public function update(Request $request, Course $course): RedirectResponse
    {
        $this->authorize('update', $course);

        $validated = $request->validate(CourseService::rules(), [], CourseService::attributes());

        $this->service->update($course, $validated);

        return back()->with('toast', ['type' => 'success', 'message' => '课程更新成功']);
    }

    public function destroy(Course $course): RedirectResponse
    {
        $this->authorize('delete', $course);

        $this->service->delete($course);

        return back()->with('toast', ['type' => 'success', 'message' => '课程删除成功']);
    }
}
