<?php

namespace App\Domain\Catalog\Data;

/**
 * 年级类型：绑定年级（特定年级学员）或通用课程。
 */
enum GradeType: string
{
    case Specific = 'specific';
    case General = 'general';

    public function label(): string
    {
        return match ($this) {
            self::Specific => '绑定年级',
            self::General => '通用课程',
        };
    }
}
