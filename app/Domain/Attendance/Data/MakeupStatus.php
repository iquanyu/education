<?php

namespace App\Domain\Attendance\Data;

/**
 * 补课安排状态（矩阵实体 11）。
 */
enum MakeupStatus: string
{
    case Pending = 'pending';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Pending => '待完成',
            self::Completed => '已完成',
            self::Cancelled => '已取消',
        };
    }
}
