<?php

namespace App\Http\Controllers\Admin\Faculty;

use App\Domain\Access\Services\DtoRedactor;
use App\Domain\Faculty\Models\Teacher;
use App\Domain\Faculty\Query\TeacherListDto;
use App\Domain\Faculty\Query\TeacherQuery;
use App\Domain\Faculty\Services\TeacherService;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

class TeacherController extends Controller
{
    public function __construct(
        protected TeacherQuery $query,
        protected TeacherService $service,
        protected DtoRedactor $redactor,
    ) {}

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', Teacher::class);

        /** @var LengthAwarePaginator<int, TeacherListDto> $paginator */
        $paginator = $this->query->paginate($request);

        /** @var Collection<int, TeacherListDto> $dtos */
        $dtos = $this->redactor->redactAll(
            Collection::make($paginator->items()),
            $request->user(),
        );
        $paginator->setCollection($dtos);

        return Inertia::render('faculty/Index', [
            'teachers' => $paginator,
            'filters' => $request->only(['search', 'status']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('create', Teacher::class);

        $validated = $request->validate(TeacherService::rules());
        $validated = TeacherService::normalizeLoginFields($validated);

        $this->service->create($validated);

        $message = ! empty($validated['create_login'])
            ? '教师创建成功，已开通登录账号'
            : '教师创建成功';

        return back()->with('toast', ['type' => 'success', 'message' => $message]);
    }

    public function update(Request $request, Teacher $teacher): RedirectResponse
    {
        $this->authorize('update', $teacher);

        $validated = $request->validate(TeacherService::rules());
        $validated = TeacherService::normalizeLoginFields($validated, $teacher);

        $this->service->update($teacher, $validated);

        return back()->with('toast', ['type' => 'success', 'message' => '教师更新成功']);
    }

    public function destroy(Teacher $teacher): RedirectResponse
    {
        $this->authorize('delete', $teacher);

        $this->service->delete($teacher);

        return back()->with('toast', ['type' => 'success', 'message' => '教师删除成功']);
    }
}
