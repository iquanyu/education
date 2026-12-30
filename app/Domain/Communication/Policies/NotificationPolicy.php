<?php

namespace App\Domain\Communication\Policies;

use App\Domain\Communication\Models\Notification;
use App\Models\User;

/**
 * 通知策略：只允许操作本人收到的通知；发送通知限 admin/staff。
 */
class NotificationPolicy
{
    public function create(User $user): bool
    {
        return $user->canManageOperations();
    }

    public function view(User $user, Notification $notification): bool
    {
        return (int) $notification->user_id === $user->id;
    }

    public function delete(User $user, Notification $notification): bool
    {
        return (int) $notification->user_id === $user->id;
    }
}
