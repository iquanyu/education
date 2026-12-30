<?php

namespace App\Domain\Catalog\Data;

/**
 * 课程类型：春秋学期课程（周中/周末每周固定）与寒暑集训课程。
 */
enum CourseType: string
{
    case SpringAutumn = 'spring_autumn';
    case WinterSummer = 'winter_summer';

    public function label(): string
    {
        return match ($this) {
            self::SpringAutumn => '春秋课程',
            self::WinterSummer => '寒暑课程',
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
