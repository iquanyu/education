<?php

namespace App\Http\Controllers\Admin\Operations;

use App\Domain\Operations\Models\OperationLog;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * 操作日志（审计只读；admin/staff）。
 */
class OperationLogController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', OperationLog::class);

        $query = OperationLog::query()
            ->with('user:id,name')
            ->when($request->filled('module'), fn ($q) => $q->where('module', $request->string('module')))
            ->when($request->filled('action'), fn ($q) => $q->where('action', $request->string('action')))
            ->when($request->filled('date_from'), fn ($q) => $q->whereDate('created_at', '>=', $request->input('date_from')))
            ->when($request->filled('date_to'), fn ($q) => $q->whereDate('created_at', '<=', $request->input('date_to')))
            ->when($request->filled('keyword'), function ($q) use ($request) {
                $keyword = (string) $request->input('keyword');
                $q->where(fn ($inner) => $inner
                    ->where('description', 'like', "%{$keyword}%")
                    ->orWhere('module', 'like', "%{$keyword}%"));
            })
            ->orderByDesc('created_at');

        $logs = $query->paginate(20)->withQueryString();

        return Inertia::render('operations/OperationLogs/Index', [
            'logs' => $logs,
            'modules' => OperationLog::moduleLabels(),
            'actions' => OperationLog::actionLabels(),
            'filters' => $request->only(['module', 'action', 'date_from', 'date_to', 'keyword']),
        ]);
    }
}
