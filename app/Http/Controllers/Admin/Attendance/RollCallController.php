<?php

namespace App\Http\Controllers\Admin\Attendance;

use App\Domain\Attendance\Query\RollCallQuery;
use App\Domain\Attendance\Services\RollCallService;
use App\Domain\Scheduling\Models\CourseClass;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * 点名（roll call）。
 */
class RollCallController extends Controller
{
    public function __construct(
        protected RollCallQuery $query,
        protected RollCallService $service,
    ) {}

    public function create(Request $request): Response
    {
        $class = CourseClass::query()->findOrFail((int) $request->query('class_id'));

        $this->authorize('view', $class);

        $form = $this->query->formData($class, $request->query('date'));

        return Inertia::render('attendance/RollCall', [
            'courseClass' => [
                'id' => $class->id,
                'name' => $class->name,
                'courseName' => $class->course->name,
                'teacherName' => $class->teacher?->name,
                'classroomName' => $class->classroom?->name,
                'startTime' => $class->start_time,
                'endTime' => $class->end_time,
                'status' => $class->status->value,
            ],
            'form' => $form,
            // 结课班级只读回看：写防线在 RollCallService，前端不再给出保存入口
            'canRecord' => ($form['readHistory'] ?? false) === false
                && $request->user()->can('attendance.record', $class),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate(RollCallService::rules());

        $class = CourseClass::query()->findOrFail((int) $validated['course_class_id']);

        $this->authorize('attendance.record', $class);

        $this->service->save($class, $request->user(), $validated);

        return back()->with('toast', ['type' => 'success', 'message' => '点名已保存']);
    }
}
