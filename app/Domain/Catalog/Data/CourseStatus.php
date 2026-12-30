<?php

namespace App\Domain\Catalog\Data;

/**
 * 课程生命周期（矩阵 #16：仅 active/finished；「停止招生」拆为 is_enrollable 布尔）。
 *
 * finished = 结课事实（不可逆，课程结课流程写入）；
 * active = 在营（含停止招生但仍在交付的课程）。
 */
enum CourseStatus: string
{
    case Active = 'active';
    case Finished = 'finished';

    public function label(): string
    {
        return match ($this) {
            self::Active => '在营',
            self::Finished => '已结课',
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
