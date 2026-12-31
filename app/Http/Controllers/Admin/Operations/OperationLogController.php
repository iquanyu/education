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

        $modules = OperationLog::moduleLabels();
        $actions = OperationLog::actionLabels();

        // 行映射：label 查表回退原值；时间本地化到分秒两级精度
        $logs->through(fn (OperationLog $log): array => [
            'id' => $log->id,
            'created_at' => $log->created_at->format('Y-m-d H:i:s'),
            'user' => $log->user?->only(['id', 'name']),
            'module_label' => $modules[$log->module] ?? $log->module,
            'action_label' => $actions[$log->action] ?? $log->action,
            'description' => $log->description,
            'old_values' => $log->old_values,
            'new_values' => $log->new_values,
        ]);

        return Inertia::render('operations/OperationLogs/Index', [
            'logs' => $logs,
            'modules' => $modules,
            'actions' => $actions,
            'filters' => $request->only(['module', 'action', 'date_from', 'date_to', 'keyword']),
        ]);
    }
}
