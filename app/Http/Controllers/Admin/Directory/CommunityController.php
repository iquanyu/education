<?php

namespace App\Http\Controllers\Admin\Directory;

use App\Domain\Directory\Models\Community;
use App\Domain\Directory\Query\CommunityQuery;
use App\Domain\Directory\Services\CommunityService;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CommunityController extends Controller
{
    public function __construct(
        protected CommunityQuery $query,
        protected CommunityService $service,
    ) {}

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', Community::class);

        return Inertia::render('directory/Communities', [
            'communities' => $this->query->paginate($request),
            'filters' => $request->only(['search']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('create', Community::class);

        $validated = $request->validate(CommunityService::rules(), [], CommunityService::attributes());

        $this->service->create($validated);

        return back()->with('toast', ['type' => 'success', 'message' => '小区创建成功']);
    }

    public function update(Request $request, Community $community): RedirectResponse
    {
        $this->authorize('update', $community);

        $validated = $request->validate(CommunityService::rules($community->id), [], CommunityService::attributes());

        $this->service->update($community, $validated);

        return back()->with('toast', ['type' => 'success', 'message' => '小区更新成功']);
    }

    public function destroy(Community $community): RedirectResponse
    {
        $this->authorize('delete', $community);

        $this->service->delete($community);

        return back()->with('toast', ['type' => 'success', 'message' => '小区删除成功']);
    }
}
