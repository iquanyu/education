<?php

namespace App\Http\Controllers\Admin\Directory;

use App\Domain\Directory\Models\School;
use App\Domain\Directory\Query\SchoolQuery;
use App\Domain\Directory\Services\SchoolService;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SchoolController extends Controller
{
    public function __construct(
        protected SchoolQuery $query,
        protected SchoolService $service,
    ) {}

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', School::class);

        return Inertia::render('directory/Schools', [
            'schools' => $this->query->paginate($request),
            'filters' => $request->only(['search', 'type']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('create', School::class);

        $validated = $request->validate(SchoolService::rules(), [], SchoolService::attributes());

        $this->service->create($validated);

        return back()->with('toast', ['type' => 'success', 'message' => '学校创建成功']);
    }

    public function update(Request $request, School $school): RedirectResponse
    {
        $this->authorize('update', $school);

        $validated = $request->validate(SchoolService::rules($school->id), [], SchoolService::attributes());

        $this->service->update($school, $validated);

        return back()->with('toast', ['type' => 'success', 'message' => '学校更新成功']);
    }

    public function destroy(School $school): RedirectResponse
    {
        $this->authorize('delete', $school);

        $this->service->delete($school);

        return back()->with('toast', ['type' => 'success', 'message' => '学校删除成功']);
    }
}
