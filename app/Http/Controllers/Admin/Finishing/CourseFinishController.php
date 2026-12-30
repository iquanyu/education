<?php

namespace App\Http\Controllers\Admin\Finishing;

use App\Domain\Catalog\Models\Course;
use App\Domain\Finishing\Models\CourseFinishReport;
use App\Domain\Finishing\Services\CourseFinishService;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * 课程结课（老仓 CourseFinishController 移植：preflight 并入 show 渲染）。
 */
class CourseFinishController extends Controller
{
    public function __construct(protected CourseFinishService $finish) {}

    public function show(Course $course): Response|RedirectResponse
    {
        $this->authorize('viewAny', CourseFinishReport::class);

        if ($course->finishReport()->exists()) {
            return redirect()->route('admin.courses.show', $course)
                ->with('toast', ['type' => 'info', 'message' => '该课程已结课']);
        }

        return Inertia::render('finishing/Finish', [
            'course' => $course->only(['id', 'name', 'lesson_price', 'total_lessons', 'status']),
            'classes' => $course->classes()
                ->with('teacher:id,name')
                ->orderBy('id')
                ->get(['id', 'name', 'teacher_id', 'start_time', 'end_time', 'class_dates', 'status'])
                ->map(fn ($class) => [
                    'id' => $class->id,
                    'name' => $class->name,
                    'teacher_name' => $class->teacher?->name,
                    'time_range' => substr((string) $class->start_time, 0, 5).'-'.substr((string) $class->end_time, 0, 5),
                    'class_dates' => $class->class_dates ?? [],
                    'status' => $class->status->value,
                ]),
            'preflight' => $this->finish->preflight($course),
        ]);
    }

    public function store(Request $request, Course $course): RedirectResponse
    {
        $this->authorize('finish', CourseFinishReport::class);

        $request->validate([
            'confirm' => ['required', 'accepted'],
        ]);

        try {
            $report = $this->finish->finish($course, (int) $request->user()->id);
        } catch (\InvalidArgumentException $e) {
            return back()->with('toast', ['type' => 'error', 'message' => $e->getMessage()]);
        }

        return redirect()->route('admin.courses.show', $course)
            ->with('toast', ['type' => 'success', 'message' => "课程已结课：结算 {$report->settled_students} 人，收款 ¥{$report->collected_amount}，结转 {$report->carried_lessons} 节"]);
    }
}
