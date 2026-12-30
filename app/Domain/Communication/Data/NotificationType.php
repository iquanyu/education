<?php

namespace App\Domain\Communication\Data;

/**
 * 通知类型（老仓五种去掉作业通知——Phase 5 考试/作业已跳过）。
 */
enum NotificationType: string
{
    case System = 'system';
    case Payment = 'payment';
    case ClassSession = 'class';
    case Attendance = 'attendance';

    public function label(): string
    {
        return match ($this) {
            self::System => '系统通知',
            self::Payment => '缴费提醒',
            self::ClassSession => '上课提醒',
            self::Attendance => '考勤通知',
        };
    }

    /** @return array<int, array{value: string, label: string}> */
    public static function options(): array
    {
        return array_map(
            fn (self $case) => ['value' => $case->value, 'label' => $case->label()],
            self::cases(),
        );
    }
}
