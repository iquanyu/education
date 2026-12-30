<?php

namespace App\Domain\Directory\Data;

/**
 * 学校类型（学员就读的公立/私立学校，配合年级班级定位同班同学）。
 */
enum SchoolType: string
{
    case Kindergarten = 'kindergarten';
    case Primary = 'primary';
    case Middle = 'middle';
    case High = 'high';

    public function label(): string
    {
        return match ($this) {
            self::Kindergarten => '幼儿园',
            self::Primary => '小学',
            self::Middle => '初中',
            self::High => '高中',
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
