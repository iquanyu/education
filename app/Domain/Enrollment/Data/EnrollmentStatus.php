<?php

namespace App\Domain\Enrollment\Data;

/**
 * 报名状态（矩阵实体 6）。
 */
enum EnrollmentStatus: string
{
    case Active = 'active';
    case Finished = 'finished';
    case Dropped = 'dropped';

    public function label(): string
    {
        return match ($this) {
            self::Active => '在读',
            self::Finished => '已结课',
            self::Dropped => '已退班',
        };
    }
}
