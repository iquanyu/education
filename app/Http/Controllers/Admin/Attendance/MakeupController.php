<?php

namespace App\Http\Controllers\Admin\Attendance;

use App\Domain\Attendance\Models\MakeupClass;
use App\Domain\Attendance\Query\MakeupTargetQuery;
use App\Domain\Attendance\Services\MakeupService;
use App\Domain\Scheduling\Models\CourseClass;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * 补课：安排 / 完成 / 取消 + 可选补入班。
 */
class MakeupController extends Controller
{
    public function __construct(
        protected MakeupService $service,
        protected MakeupTargetQuery $query,
    ) {}

    /**
     * 可选补入班（同课程、开课中、课表含该日、附余位）。
     */
    public function available(Request $request): JsonResponse
    {
        $class = CourseClass::query()->findOrFail((int) $request->query('original_class_id'));

        $this->authorize('view', $class);

        $validated = $request->validate([
            'date' => ['required', 'date'],
        ]);

        return response()->json([
            'classes' => $this->query->availableFor($class, $validated['date']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate(MakeupService::scheduleRules());

        $originalClass = CourseClass::query()->findOrFail((int) $validated['original_class_id']);
        $makeupClass = CourseClass::query()->findOrFail((int) $validated['makeup_class_id']);

        // 教师须任教两班（老仓口径），admin/staff 全量
        $user = $request->user();

        if (! $user->canManageOperations()) {
            $teacherId = $user->teacher?->id;

            $ownsBoth = $teacherId !== null
                && $originalClass->teacher_id === $teacherId
                && $makeupClass->teacher_id === $teacherId;

            if (! $ownsBoth) {
                abort(403, '教师只能为自己任教的班级安排补课');
            }
        }

        $this->service->schedule($validated, $user);

        return back()->with('toast', ['type' => 'success', 'message' => '补课已安排']);
    }

    public function complete(Request $request, MakeupClass $makeup): RedirectResponse
    {
        $class = CourseClass::query()->findOrFail($makeup->original_class_id);

        $this->authorize('attendance.record', $class);

        $this->service->complete($makeup, $request->user());

        return back()->with('toast', ['type' => 'success', 'message' => '补课已完成']);
    }

    public function cancel(Request $request, MakeupClass $makeup): RedirectResponse
    {
        $class = CourseClass::query()->findOrFail($makeup->original_class_id);

        $this->authorize('attendance.record', $class);

        $this->service->cancel($makeup, $request->user());

        return back()->with('toast', ['type' => 'success', 'message' => '补课已取消']);
    }
}
