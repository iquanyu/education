<?php

namespace App\Http\Controllers\Admin\Operations;

use App\Domain\Operations\Models\OperationLog;
use App\Domain\Operations\Services\BatchOperationService;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * 批量通知（老仓 notifications 批量发送入口；admin/staff）。
 */
class BatchNotificationController extends Controller
{
    public function __construct(protected BatchOperationService $batch) {}

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('viewAny', OperationLog::class);

        $validated = $request->validate([
            'user_ids' => ['required', 'array', 'min:1'],
            'user_ids.*' => ['integer', 'exists:users,id'],
            'title' => ['required', 'string', 'max:100'],
            'content' => ['required', 'string', 'max:2000'],
            'link' => ['nullable', 'string', 'max:255'],
            'type' => ['nullable', 'string', 'in:system,payment,class,attendance'],
        ]);

        $result = $this->batch->notifyUsers(
            array_values(array_map('intval', $validated['user_ids'])),
            $validated['title'],
            $validated['content'],
            $validated['link'] ?? null,
            $validated['type'] ?? 'system',
        );

        return back()->with('success', "已批量发送 {$result['sent']} 条通知");
    }
}
