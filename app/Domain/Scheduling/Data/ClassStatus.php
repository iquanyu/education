<?php

namespace App\Domain\Scheduling\Data;

/**
 * 班级状态（矩阵实体 3）。
 *
 * active/finished = 事实；inactive = 停课区间的派生缓存，
 * 停课/复课动作是唯一写入口（Scheduling/Actions，Phase 2+）。
 */
enum ClassStatus: string
{
    case Active = 'active';
    case Inactive = 'inactive';
    case Finished = 'finished';

    public function label(): string
    {
        return match ($this) {
            self::Active => '开课中',
            self::Inactive => '已停课',
            self::Finished => '已结课',
        };
    }
}
