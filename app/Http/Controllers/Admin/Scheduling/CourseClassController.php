<?php

namespace App\Http\Controllers\Admin\Scheduling;

use App\Domain\Access\Services\DtoRedactor;
use App\Domain\Attendance\Query\StatisticsQuery;
use App\Domain\Billing\Query\PaymentQuery;
use App\Domain\Catalog\Query\CourseQuery;
use App\Domain\Directory\Models\Classroom;
use App\Domain\Enrollment\Query\RosterQuery;
use App\Domain\Faculty\Models\Teacher;
use App\Domain\Scheduling\Actions\ResumeClass;
use App\Domain\Scheduling\Actions\SuspendClass;
use App\Domain\Scheduling\Models\CourseClass;
use App\Domain\Scheduling\Query\ClassQuery;
use App\Domain\Scheduling\Services\ClassService;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CourseClassController extends Controller
{
    public function __construct(
        protected ClassQuery $query,
        protected ClassService $service,
        protected CourseQuery $courseQuery,
        protected RosterQuery $rosterQuery,
        protected DtoRedactor $redactor,
        protected SuspendClass $suspendClass,
        protected ResumeClass $resumeClass,
        protected StatisticsQuery $attendanceQuery,
        protected PaymentQuery $paymentQuery,
    ) {}

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', CourseClass::class);

        return Inertia::render('scheduling/Index', [
            'classes' => $this->query->paginate($request),
            'courses' => $this->courseQuery->forSelect(),
            'teachers' => Teacher::query()->where('status', 'active')
                ->orderBy('name')->get(['id', 'name'])->map(fn ($t) => ['value' => $t->id, 'label' => $t->name])->values()->all(),
            'classrooms' => Classroom::query()->where('status', '!=', 'maintenance')
                ->orderBy('name')->get(['id', 'name', 'capacity'])->map(fn ($c) => ['value' => $c->id, 'label' => $c->name, 'capacity' => $c->capacity])->values()->all(),
            'filters' => $request->only(['search', 'status', 'course_id']),
        ]);
    }

    /**
     * 班级详情：头部信息 + 在读名单（PII 按查看者脱敏）+ 转班目标。
     */
    public function show(Request $request, CourseClass $class): Response
    {
        $this->authorize('view', $class);

        $roster = $this->redactor->redactAll(
            $this->rosterQuery->forClass($class),
            $request->user(),
        );

        return Inertia::render('scheduling/Show', [
            'courseClass' => $this->query->detail($class),
            'roster' => $roster->values()->all(),
            'transferTargets' => $this->query->transferTargets($class->id),
            'suspensions' => $this->query->suspensions($class),
            'attendanceMatrix' => $this->attendanceQuery->matrixForClass($class),
            'substitutions' => $this->query->substitutions($class),
            'substituteTeachers' => Teacher::query()->where('status', 'active')
                ->whereKeyNot($class->teacher_id ?? 0)
                ->orderBy('name')->get(['id', 'name'])
                ->map(fn ($t) => ['value' => $t->id, 'label' => $t->name])->values()->all(),
            'classPayments' => $this->paymentQuery->forClass($class),
            // 课表全量日期（含未来）+ 排除日期 + 备注：详情页日期 chips 区
            'classDates' => $class->class_dates ?? [],
            'excludedDates' => $class->excluded_dates ?? [],
            'remark' => $class->remark,
        ]);
    }

    /**
     * 停课动作（矩阵 §6-F：status=inactive 唯一写入口）。
     */
    public function suspend(Request $request, CourseClass $class): RedirectResponse
    {
        $this->authorize('update', $class);

        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:200'],
            'started_on' => ['nullable', 'date'],
        ]);

        $this->suspendClass->execute($class, $request->user(), $validated);

        return back()->with('toast', ['type' => 'success', 'message' => '班级已停课']);
    }

    /**
     * 复课动作（剩余课表重检教师/教室冲突，冲突硬阻断）。
     */
    public function resume(Request $request, CourseClass $class): RedirectResponse
    {
        $this->authorize('update', $class);

        $validated = $request->validate([
            'resumed_on' => ['nullable', 'date'],
        ]);

        $this->resumeClass->execute($class, $request->user(), $validated);

        return back()->with('toast', ['type' => 'success', 'message' => '班级已复课']);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('create', CourseClass::class);

        $validated = $request->validate(ClassService::rules(), [], ClassService::attributes());

        $this->service->create($validated);

        return back()->with('toast', ['type' => 'success', 'message' => '班级创建成功']);
    }

    public function update(Request $request, CourseClass $class): RedirectResponse
    {
        $this->authorize('update', $class);

        $validated = $request->validate(ClassService::rules(), [], ClassService::attributes());

        $this->service->update($class, $validated);

        return back()->with('toast', ['type' => 'success', 'message' => '班级更新成功']);
    }

    public function destroy(CourseClass $class): RedirectResponse
    {
        $this->authorize('delete', $class);

        $this->service->delete($class);

        return back()->with('toast', ['type' => 'success', 'message' => '班级删除成功']);
    }
}
