<?php

namespace App\Domain\Operations\Services;

use App\Domain\Communication\Data\NotificationType;
use App\Domain\Communication\Services\NotificationService;
use App\Domain\Operations\Models\OperationLog;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * 批量操作（老仓 BatchOperationService 移植，站内信口径）。
 */
class BatchOperationService
{
    public function __construct(protected NotificationService $notifications) {}

    /**
     * 批量发送站内通知。
     *
     * @param  list<int>  $userIds
     * @return array{sent: int}
     */
    public function notifyUsers(array $userIds, string $title, string $content, ?string $link = null, string $type = 'system'): array
    {
        $userIds = array_values(array_unique(array_filter($userIds)));

        if ($userIds === []) {
            throw ValidationException::withMessages([
                'user_ids' => '请至少选择一位接收人。',
            ]);
        }

        $existing = User::query()->whereIn('id', $userIds)->pluck('id')->all();
        if (count($existing) !== count($userIds)) {
            throw ValidationException::withMessages([
                'user_ids' => '部分接收人不存在。',
            ]);
        }

        DB::transaction(function () use ($existing, $title, $content, $link, $type): void {
            foreach ($existing as $userId) {
                $this->notifications->send((int) $userId, $title, $content, NotificationType::from($type), $link);
            }
        });

        OperationLogService::log(
            OperationLog::MODULE_SYSTEM,
            OperationLog::ACTION_CREATE,
            "批量发送通知「{$title}」给 ".count($existing).' 位接收人',
            null,
            null,
            null,
            ['count' => count($existing), 'title' => $title],
        );

        return ['sent' => count($existing)];
    }
}
