<?php

namespace App\Domain\Operations\Services;

use App\Domain\Operations\Models\OperationLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Request;

/**
 * 操作日志服务（老仓 OperationLogService 移植）。
 *
 * 白名单字段记录 + 敏感字段掩码（手机号首 3 末 4、地址首尾各 1 字、
 * 口令类全掩码）；多字节字符按字符截取，非法 UTF-8 直接全掩码——
 * 按字节截断会写出非法 UTF-8 JSON，入库即 500。
 */
class OperationLogService
{
    /** @var list<string> */
    private const SENSITIVE_KEYS = [
        'phone',
        'parent_phone',
        'emergency_phone',
        'password',
        'remember_token',
        'wechat_openid',
        'address',
        'birth_date',
    ];

    /** @var list<string> */
    private const ALLOWED_KEYS = [
        'id',
        'name',
        'status',
        'role',
        'title',
        'course_id',
        'teacher_id',
        'classroom_id',
        'student_id',
        'course_class_id',
        'payment_status',
        'billing_mode',
        'final_amount',
        'package_lessons',
        'lessons_purchased',
        'lessons_credited',
        'payment_method',
        'payment_date',
        'start_date',
        'end_date',
        'start_time',
        'end_time',
        'max_students',
        'class_dates',
        'remark',
        'grade',
        'school_id',
        'community_id',
        'parent_name',
        'gender',
        'birthday',
        'created_at',
        'updated_at',
        'email',
        'count',
        'lessons',
        'ledger_id',
        'tags',
        'students',
        'user_id',
        'subject',
        'reason',
        'note',
        'type',
        'amount',
        'exam_date',
        'exam_type',
        'essay_topics',
        'essay_topics_count',
        'skill_items_by_grade',
        'filters',
        'results_count',
    ];

    /**
     * @param  array<string, mixed>|null  $oldValues
     * @param  array<string, mixed>|null  $newValues
     */
    public static function log(
        string $module,
        string $action,
        string $description,
        ?string $modelType = null,
        ?int $modelId = null,
        ?array $oldValues = null,
        ?array $newValues = null,
    ): OperationLog {
        return OperationLog::query()->create([
            'user_id' => Auth::id(),
            'module' => $module,
            'action' => $action,
            'description' => $description,
            'model_type' => $modelType,
            'model_id' => $modelId,
            'old_values' => $oldValues,
            'new_values' => $newValues,
            'ip_address' => Request::ip(),
            'user_agent' => Request::userAgent(),
        ]);
    }

    /** @param  array<string, mixed>|null  $newValues */
    public static function logCreate(string $module, string $description, ?Model $model = null, ?array $newValues = null): OperationLog
    {
        return self::log(
            $module,
            OperationLog::ACTION_CREATE,
            $description,
            $model?->getMorphClass(),
            $model?->getKey(),
            null,
            $newValues ?? $model?->toArray(),
        );
    }

    /** @param  array<string, mixed>|null  $oldValues */
    public static function logDelete(string $module, string $description, ?Model $model = null, ?array $oldValues = null): OperationLog
    {
        return self::log(
            $module,
            OperationLog::ACTION_DELETE,
            $description,
            $model?->getMorphClass(),
            $model?->getKey(),
            $oldValues ?? $model?->toArray(),
            null,
        );
    }

    /**
     * @param  array<string, mixed>|null  $oldValues
     * @param  array<string, mixed>|null  $newValues
     */
    public static function logUpdate(string $module, string $description, ?Model $model = null, ?array $oldValues = null, ?array $newValues = null): OperationLog
    {
        return self::log(
            $module,
            OperationLog::ACTION_UPDATE,
            $description,
            $model?->getMorphClass(),
            $model?->getKey(),
            $oldValues,
            $newValues ?? $model?->toArray(),
        );
    }

    /**
     * @param  array<string, mixed>|null  $newValues
     */
    public static function logEnroll(string $module, string $description, ?Model $model = null, ?array $newValues = null): OperationLog
    {
        return self::log(
            $module,
            OperationLog::ACTION_ENROLL,
            $description,
            $model?->getMorphClass(),
            $model?->getKey(),
            null,
            $newValues ?? $model?->toArray(),
        );
    }

    /**
     * @param  array<string, mixed>|null  $oldValues
     */
    public static function logWithdraw(string $module, string $description, ?Model $model = null, ?array $oldValues = null): OperationLog
    {
        return self::log(
            $module,
            OperationLog::ACTION_WITHDRAW,
            $description,
            $model?->getMorphClass(),
            $model?->getKey(),
            $oldValues ?? $model?->toArray(),
            null,
        );
    }

    /**
     * @param  array<string, mixed>|null  $values
     * @return array<string, mixed>|null
     */
    public static function sanitizeValues(?array $values): ?array
    {
        if ($values === null) {
            return null;
        }

        $sanitized = [];

        foreach ($values as $key => $value) {
            $keyString = (string) $key;

            if (in_array($keyString, self::SENSITIVE_KEYS, true)) {
                $sanitized[$keyString] = self::maskSensitive($keyString, $value);

                continue;
            }

            if (! in_array($keyString, self::ALLOWED_KEYS, true)) {
                continue;
            }

            $sanitized[$keyString] = $value;
        }

        return $sanitized;
    }

    private static function maskSensitive(string $key, mixed $value): mixed
    {
        if ($value === null || $value === '') {
            return $value;
        }

        if (in_array($key, ['password', 'remember_token', 'wechat_openid'], true)) {
            return '[redacted]';
        }

        $string = (string) $value;

        // 存量脏数据（非法 UTF-8）直接全掩码，避免写入 JSON 列时抛异常
        if (! mb_check_encoding($string, 'UTF-8')) {
            return '****';
        }

        $length = mb_strlen($string, 'UTF-8');

        if ($length <= 4) {
            return '****';
        }

        // 纯 ASCII（手机号等）保持首 3 末 4；含多字节字符（地址等）只留首尾各 1 字。
        // 必须按字符截取：按字节截断多字节字符会产生非法 UTF-8，写 JSON 列时直接 500。
        if (strlen($string) === $length) {
            return mb_substr($string, 0, 3, 'UTF-8')
                .str_repeat('*', max(4, $length - 7))
                .mb_substr($string, -4, null, 'UTF-8');
        }

        return mb_substr($string, 0, 1, 'UTF-8')
            .str_repeat('*', max(4, $length - 2))
            .mb_substr($string, -1, null, 'UTF-8');
    }
}
