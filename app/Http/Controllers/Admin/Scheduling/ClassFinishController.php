<?php

namespace App\Http\Controllers\Admin\Scheduling;

use App\Domain\Scheduling\Actions\FinishClass;
use App\Domain\Scheduling\Models\CourseClass;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

/**
 * 班级结课（2026-12-30 拍板：滚动开班场景单班清算；preflight 并入确认页渲染）。
 */
class ClassFinishController extends Controller
{
    public function __construct(protected FinishClass $finish) {}

    public function show(CourseClass $class): Response|RedirectResponse
    {
        $this->authorize('update', $class);

        if ($class->finishReport()->exists()) {
            return redirect()->route('admin.classes.show', $class)
                ->with('toast', ['type' => 'info', 'message' => '该班级已结课']);
        }

        $class->load('course:id,name,lesson_price,total_lessons');

        return Inertia::render('scheduling/Finish', [
            'classInfo' => [
                'id' => $class->id,
                'name' => $class->name,
                'course_name' => $class->course?->name,
                'lesson_price' => (float) $class->course?->lesson_price,
                'class_dates' => $class->class_dates ?? [],
            ],
            'preflight' => $this->finish->preflight($class),
        ]);
    }

    public function store(Request $request, CourseClass $class): RedirectResponse
    {
        $this->authorize('update', $class);

        $request->validate([
            'confirm' => ['required', 'accepted'],
        ]);

        try {
            $report = $this->finish->finish($class, (int) $request->user()->id);
        } catch (InvalidArgumentException $e) {
            return back()->with('toast', ['type' => 'error', 'message' => $e->getMessage()]);
        }

        return redirect()->route('admin.classes.show', $class)
            ->with('toast', ['type' => 'success', 'message' => "班级已结课：结算 {$report->settled_students} 人，收款 ¥{$report->collected_amount}，结转 {$report->carried_lessons} 节（课程保持开课中）"]);
    }
}
