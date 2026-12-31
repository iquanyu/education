<?php

namespace App\Http\Controllers\Admin\Directory;

use App\Domain\Directory\Models\Classroom;
use App\Domain\Directory\Query\ClassroomQuery;
use App\Domain\Directory\Services\ClassroomService;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ClassroomController extends Controller
{
    public function __construct(
        protected ClassroomQuery $query,
        protected ClassroomService $service,
    ) {}

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', Classroom::class);

        return Inertia::render('directory/Classrooms', [
            'classrooms' => $this->query->paginate($request),
            'filters' => $request->only(['search', 'status']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('create', Classroom::class);

        $validated = $request->validate(ClassroomService::rules(), [], ClassroomService::attributes());

        $this->service->create($validated);

        return back()->with('toast', ['type' => 'success', 'message' => '教室创建成功']);
    }

    public function update(Request $request, Classroom $classroom): RedirectResponse
    {
        $this->authorize('update', $classroom);

        $validated = $request->validate(ClassroomService::rules(), [], ClassroomService::attributes());

        $this->service->update($classroom, $validated);

        return back()->with('toast', ['type' => 'success', 'message' => '教室更新成功']);
    }

    public function destroy(Classroom $classroom): RedirectResponse
    {
        $this->authorize('delete', $classroom);

        $this->service->delete($classroom);

        return back()->with('toast', ['type' => 'success', 'message' => '教室删除成功']);
    }
}
