<?php

namespace App\Http\Controllers\Admin\Student;

use App\Domain\Access\Services\DtoRedactor;
use App\Domain\Student\Models\Student;
use App\Domain\Student\Query\StudentListDto;
use App\Domain\Student\Query\StudentQuery;
use App\Domain\Student\Services\StudentService;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

class StudentController extends Controller
{
    public function __construct(
        protected StudentQuery $query,
        protected StudentService $service,
        protected DtoRedactor $redactor,
    ) {}

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', Student::class);

        /** @var LengthAwarePaginator<int, StudentListDto> $paginator */
        $paginator = $this->query->paginate($request);

        // PII 中央脱敏（teacher 一律打码）
        /** @var Collection<int, StudentListDto> $dtos */
        $dtos = $this->redactor->redactAll(
            Collection::make($paginator->items()),
            $request->user(),
        );
        $paginator->setCollection($dtos);

        return Inertia::render('student/Index', [
            'students' => $paginator,
            'filters' => $request->only(['search', 'school_id', 'grade', 'community_id']),
            'canFinishStudents' => $request->user()->canManageOperations(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('create', Student::class);

        $validated = $request->validate(StudentService::rules());

        $this->service->create($validated);

        return back()->with('toast', ['type' => 'success', 'message' => '学员创建成功']);
    }

    public function update(Request $request, Student $student): RedirectResponse
    {
        $this->authorize('update', $student);

        $validated = $request->validate(StudentService::rules());

        $this->service->update($student, $validated);

        return back()->with('toast', ['type' => 'success', 'message' => '学员更新成功']);
    }

    public function destroy(Student $student): RedirectResponse
    {
        $this->authorize('delete', $student);

        $this->service->delete($student);

        return back()->with('toast', ['type' => 'success', 'message' => '学员删除成功']);
    }
}
