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

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('create', Course::class);

        $validated = $request->validate(CourseService::rules());

        $this->service->create($validated);

        return back()->with('toast', ['type' => 'success', 'message' => '课程创建成功']);
    }

    public function update(Request $request, Course $course): RedirectResponse
    {
        $this->authorize('update', $course);

        $validated = $request->validate(CourseService::rules());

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
