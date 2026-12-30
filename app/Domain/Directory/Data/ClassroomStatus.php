<?php

namespace App\Domain\Directory\Data;

/**
 * 教室状态。
 */
enum ClassroomStatus: string
{
    case Available = 'available';
    case InUse = 'in_use';
    case Maintenance = 'maintenance';

    public function label(): string
    {
        return match ($this) {
            self::Available => '空闲',
            self::InUse => '使用中',
            self::Maintenance => '维护中',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return array_reduce(
            self::cases(),
            fn (array $carry, self $case) => $carry + [$case->value => $case->label()],
            [],
        );
    }
}
