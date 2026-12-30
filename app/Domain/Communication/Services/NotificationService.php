<?php

namespace App\Domain\Communication\Services;

use App\Domain\Communication\Data\NotificationType;
use App\Domain\Communication\Models\Notification;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Model;

/**
 * 站内通知服务（老仓 NotificationService 移植；Auth 改为显式传 User）。
 */
class NotificationService
{
    /**
     * 发送一条站内通知（通知写入的唯一入口）。
     */
    public function send(int $userId, string $title, string $content, NotificationType $type = NotificationType::System, ?string $link = null, ?Model $notifiable = null): Notification
    {
        return Notification::query()->create([
            'user_id' => $userId,
            'type' => $type->value,
            'title' => $title,
            'content' => $content,
            'link' => $link,
            'notifiable_type' => $notifiable ? $notifiable->getMorphClass() : User::class,
            'notifiable_id' => $notifiable ? $notifiable->getKey() : $userId,
        ]);
    }

    /**
     * 当前用户的通知列表（类型/已读/关键字筛选）。
     *
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, Notification>
     */
    public function list(User $viewer, array $filters, int $perPage = 15): LengthAwarePaginator
    {
        return Notification::query()
            ->where('user_id', $viewer->id)
            ->when($filters['type'] ?? null, fn ($query, $type) => $query->where('type', $type))
            ->when(
                ($filters['is_read'] ?? null) !== null && $filters['is_read'] !== '',
                fn ($query) => $query->where('is_read', filter_var($filters['is_read'], FILTER_VALIDATE_BOOL)),
            )
            ->when($filters['search'] ?? null, function ($query, $search) {
                $query->where(fn ($inner) => $inner
                    ->where('title', 'like', "%{$search}%")
                    ->orWhere('content', 'like', "%{$search}%"));
            })
            ->orderByDesc('created_at')
            ->paginate($perPage)
            ->withQueryString();
    }

    /** @return array{total: int, unread: int, today: int} */
    public function stats(User $viewer): array
    {
        return [
            'total' => Notification::query()->where('user_id', $viewer->id)->count(),
            'unread' => Notification::query()->where('user_id', $viewer->id)->where('is_read', false)->count(),
            'today' => Notification::query()->where('user_id', $viewer->id)->whereDate('created_at', today())->count(),
        ];
    }

    public function detail(User $viewer, Notification $notification): Notification
    {
        $this->assertOwned($viewer, $notification);
        $notification->markAsRead();

        return $notification;
    }

    public function markAsRead(User $viewer, Notification $notification): void
    {
        $this->assertOwned($viewer, $notification);
        $notification->markAsRead();
    }

    public function markAllAsRead(User $viewer): void
    {
        Notification::query()
            ->where('user_id', $viewer->id)
            ->where('is_read', false)
            ->update([
                'is_read' => true,
                'read_at' => now(),
            ]);
    }

    public function delete(User $viewer, Notification $notification): void
    {
        $this->assertOwned($viewer, $notification);
        $notification->delete();
    }

    /**
     * @param  list<int>  $ids
     */
    public function bulkDelete(User $viewer, array $ids): int
    {
        return Notification::query()
            ->where('user_id', $viewer->id)
            ->whereIn('id', $ids)
            ->delete();
    }

    protected function assertOwned(User $viewer, Notification $notification): void
    {
        abort_unless((int) $notification->user_id === $viewer->id, 403);
    }
}
