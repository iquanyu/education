<?php

namespace App\Http\Controllers\Admin\Student;

use App\Domain\Student\Models\Student;
use App\Domain\Student\Models\StudentCustomTag;
use App\Domain\Student\Services\StudentCustomTagService;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * 学员自定义标签管理（基础数据组页面）。
 */
class StudentCustomTagController extends Controller
{
    public function __construct(
        protected StudentCustomTagService $service,
    ) {}

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', Student::class);

        return Inertia::render('student/Tags', [
            'tags' => $this->service->listWithCounts(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->user()->canManageOperations() || abort(403);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:32'],
        ]);

        try {
            $this->service->store($validated['name']);
        } catch (ValidationException $e) {
            return back()->with('toast', ['type' => 'error', 'message' => collect($e->errors())->flatten()->first()]);
        }

        return back()->with('toast', ['type' => 'success', 'message' => '标签创建成功']);
    }

    public function update(Request $request, StudentCustomTag $student_tag): RedirectResponse
    {
        $request->user()->canManageOperations() || abort(403);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:32'],
        ]);

        try {
            $this->service->update($student_tag, $validated['name']);
        } catch (ValidationException $e) {
            return back()->with('toast', ['type' => 'error', 'message' => collect($e->errors())->flatten()->first()]);
        }

        return back()->with('toast', ['type' => 'success', 'message' => '标签更新成功']);
    }

    public function destroy(Request $request, StudentCustomTag $student_tag): RedirectResponse
    {
        $request->user()->canManageOperations() || abort(403);

        $this->service->destroy($student_tag);

        return back()->with('toast', ['type' => 'success', 'message' => '标签删除成功']);
    }
}
