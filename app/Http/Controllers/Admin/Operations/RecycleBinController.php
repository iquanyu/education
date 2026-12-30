<?php

namespace App\Http\Controllers\Admin\Operations;

use App\Domain\Operations\Models\OperationLog;
use App\Domain\Operations\Services\RecycleBinService;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * 回收站（软删记录统一查看与恢复；admin/staff）。
 */
class RecycleBinController extends Controller
{
    public function __construct(protected RecycleBinService $recycleBin) {}

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', OperationLog::class);

        $type = $request->string('type', 'all')->toString();

        return Inertia::render('operations/RecycleBin/Index', [
            'items' => $this->recycleBin->list($type),
            'counts' => $this->recycleBin->counts(),
            'types' => array_map(
                fn (string $key, array $meta) => ['value' => $key, 'label' => $meta['label']],
                array_keys($this->recycleBin->types()),
                array_values($this->recycleBin->types()),
            ),
            'filters' => $request->only(['type']),
        ]);
    }

    public function restore(Request $request): RedirectResponse
    {
        $this->authorize('viewAny', OperationLog::class);

        $validated = $request->validate([
            'type' => ['required', 'string'],
            'id' => ['required', 'integer'],
        ]);

        $this->recycleBin->restore($validated['type'], (int) $validated['id']);

        return back()->with('success', '已恢复');
    }
}
