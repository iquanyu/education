<?php

namespace App\Domain\Examination\Data;

/**
 * 考试类型（老仓 ExamType 移植）。
 */
enum ExamType: string
{
    case Monthly = 'monthly';
    case Midterm = 'midterm';
    case Final = 'final';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Monthly => '月考',
            self::Midterm => '期中',
            self::Final => '期末',
            self::Other => '其他',
        };
    }

    /** @return array<string, string> value => label */
    public static function options(): array
    {
        return array_reduce(
            self::cases(),
            fn (array $carry, self $case): array => $carry + [$case->value => $case->label()],
            [],
        );
    }
}
