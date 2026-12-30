<?php

namespace App\Http\Controllers\Admin\Scheduling;

use App\Domain\Access\Services\DtoRedactor;
use App\Domain\Catalog\Query\CourseQuery;
use App\Domain\Directory\Models\Classroom;
use App\Domain\Enrollment\Query\RosterQuery;
use App\Domain\Faculty\Models\Teacher;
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
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('create', CourseClass::class);

        $validated = $request->validate(ClassService::rules());

        $this->service->create($validated);

        return back()->with('toast', ['type' => 'success', 'message' => '班级创建成功']);
    }

    public function update(Request $request, CourseClass $class): RedirectResponse
    {
        $this->authorize('update', $class);

        $validated = $request->validate(ClassService::rules());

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
