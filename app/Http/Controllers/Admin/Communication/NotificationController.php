<?php

namespace App\Http\Controllers\Admin\Communication;

use App\Domain\Communication\Data\NotificationType;
use App\Domain\Communication\Models\Notification;
use App\Domain\Communication\Services\NotificationService;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Enum;
use Inertia\Inertia;
use Inertia\Response;

/**
 * 站内通知中心（老仓 NotificationController 移植）。
 *
 * 列表/已读只操作本人通知；发送通知限 admin/staff。
 */
class NotificationController extends Controller
{
    public function __construct(protected NotificationService $notifications) {}

    public function index(Request $request): Response
    {
        return Inertia::render('notifications/Index', [
            'notifications' => $this->notifications->list($request->user(), $request->only(['type', 'is_read', 'search'])),
            'stats' => $this->notifications->stats($request->user()),
            'filters' => $request->only(['type', 'is_read', 'search']),
            'types' => NotificationType::options(),
        ]);
    }

    public function create(): Response
    {
        $this->authorize('create', Notification::class);

        return Inertia::render('notifications/Create', [
            'users' => User::query()->orderBy('name')->get(['id', 'name']),
            'types' => NotificationType::options(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('create', Notification::class);

        $validated = $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'type' => ['required', 'string', new Enum(NotificationType::class)],
            'title' => ['required', 'string', 'max:100'],
            'content' => ['required', 'string', 'max:2000'],
            'link' => ['nullable', 'string', 'max:255'],
        ]);

        $this->notifications->send(
            (int) $validated['user_id'],
            $validated['title'],
            $validated['content'],
            NotificationType::from($validated['type']),
            $validated['link'] ?? null,
        );

        return redirect()->route('admin.notifications.index')
            ->with('success', '通知发送成功');
    }

    public function show(Request $request, Notification $notification): Response
    {
        $this->authorize('view', $notification);

        return Inertia::render('notifications/Show', [
            'notification' => $this->notifications->detail($request->user(), $notification),
        ]);
    }

    public function markAsRead(Request $request, Notification $notification): RedirectResponse
    {
        $this->authorize('view', $notification);
        $this->notifications->markAsRead($request->user(), $notification);

        return back()->with('success', '通知已标记为已读');
    }

    public function markAllAsRead(Request $request): RedirectResponse
    {
        $this->notifications->markAllAsRead($request->user());

        return back()->with('success', '所有通知已标记为已读');
    }

    public function destroy(Request $request, Notification $notification): RedirectResponse
    {
        $this->authorize('delete', $notification);
        $this->notifications->delete($request->user(), $notification);

        return redirect()->route('admin.notifications.index')
            ->with('success', '通知已删除');
    }

    public function bulkDelete(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
        ]);

        $count = $this->notifications->bulkDelete($request->user(), $validated['ids']);

        return back()->with('success', "已删除 {$count} 条通知");
    }
}
