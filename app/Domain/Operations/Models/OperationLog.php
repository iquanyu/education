<?php

namespace App\Domain\Operations\Models;

use App\Domain\Operations\Services\OperationLogService;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 操作日志（审计；写入必经 OperationLogService，模型层再兜底脱敏）。
 *
 * @property int $id
 * @property int|null $user_id
 * @property string $module
 * @property string $action
 * @property string $description
 * @property string|null $model_type
 * @property int|null $model_id
 * @property array<string, mixed>|null $old_values
 * @property array<string, mixed>|null $new_values
 * @property string|null $ip_address
 * @property string|null $user_agent
 */
class OperationLog extends Model
{
    public const MODULE_STUDENT = 'student';

    public const MODULE_COURSE = 'course';

    public const MODULE_CLASS = 'class';

    public const MODULE_CLASSROOM = 'classroom';

    public const MODULE_TEACHER = 'teacher';

    public const MODULE_ENROLLMENT = 'enrollment';

    public const MODULE_ATTENDANCE = 'attendance';

    public const MODULE_SCHOOL = 'school';

    public const MODULE_COMMUNITY = 'community';

    public const MODULE_BILLING = 'billing';

    public const MODULE_CREDIT = 'credit';

    public const MODULE_SYSTEM = 'system';

    public const MODULE_EXAM = 'exam';

    public const MODULE_EXAM_SKILL_ITEM = 'exam_skill_item';

    public const MODULE_STUDENT_TAG = 'student_tag';

    public const ACTION_CREATE = 'create';

    public const ACTION_UPDATE = 'update';

    public const ACTION_DELETE = 'delete';

    public const ACTION_ENROLL = 'enroll';

    public const ACTION_WITHDRAW = 'withdraw';

    public const ACTION_TRANSFER = 'transfer';

    public const ACTION_REFUND = 'refund';

    public const ACTION_EXPORT = 'export';

    public const ACTION_IMPORT = 'import';

    public const ACTION_FINISH = 'finish';

    public const ACTION_RESUME = 'resume';

    public const ACTION_RECORD_RESULT = 'record_result';

    /** @return array<string, string> */
    public static function moduleLabels(): array
    {
        return [
            self::MODULE_STUDENT => '学员管理',
            self::MODULE_COURSE => '课程管理',
            self::MODULE_CLASS => '班级管理',
            self::MODULE_CLASSROOM => '教室管理',
            self::MODULE_TEACHER => '教师管理',
            self::MODULE_ENROLLMENT => '学员报名',
            self::MODULE_ATTENDANCE => '考勤管理',
            self::MODULE_SCHOOL => '学校管理',
            self::MODULE_COMMUNITY => '小区管理',
            self::MODULE_BILLING => '缴费退费',
            self::MODULE_CREDIT => '课次账',
            self::MODULE_SYSTEM => '系统设置',
            self::MODULE_EXAM => '考试管理',
            self::MODULE_EXAM_SKILL_ITEM => '考试知识点',
            self::MODULE_STUDENT_TAG => '学员标签',
        ];
    }

    /** @return array<string, string> */
    public static function actionLabels(): array
    {
        return [
            self::ACTION_CREATE => '创建',
            self::ACTION_UPDATE => '更新',
            self::ACTION_DELETE => '删除',
            self::ACTION_ENROLL => '报名',
            self::ACTION_WITHDRAW => '退课',
            self::ACTION_TRANSFER => '转班',
            self::ACTION_REFUND => '退费',
            self::ACTION_EXPORT => '导出',
            self::ACTION_IMPORT => '导入',
            self::ACTION_FINISH => '结课',
            self::ACTION_RESUME => '复课',
            self::ACTION_RECORD_RESULT => '录入成绩',
        ];
    }

    protected $fillable = [
        'user_id',
        'module',
        'action',
        'description',
        'model_type',
        'model_id',
        'old_values',
        'new_values',
        'ip_address',
        'user_agent',
    ];

    protected function casts(): array
    {
        return [
            'old_values' => 'array',
            'new_values' => 'array',
        ];
    }

    protected static function booted(): void
    {
        // 兜底脱敏：直写模型的调用也过一遍白名单 + 敏感字段掩码
        static::saving(function (OperationLog $log): void {
            if (is_array($log->old_values)) {
                $log->old_values = OperationLogService::sanitizeValues($log->old_values);
            }

            if (is_array($log->new_values)) {
                $log->new_values = OperationLogService::sanitizeValues($log->new_values);
            }
        });
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function getModuleLabelAttribute(): string
    {
        return self::moduleLabels()[$this->module] ?? $this->module;
    }

    public function getActionLabelAttribute(): string
    {
        return self::actionLabels()[$this->action] ?? $this->action;
    }

    /** 人话摘要：模块 · 动作 · 描述。 */
    public function getSummaryAttribute(): string
    {
        $parts = array_filter([
            $this->module_label,
            $this->action_label,
            $this->description,
        ]);

        return implode(' · ', $parts);
    }
}
