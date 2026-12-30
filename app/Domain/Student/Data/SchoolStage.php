<?php

namespace App\Domain\Student\Data;

/**
 * 学段（配合学校类型定位年级段）。
 */
enum SchoolStage: string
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

    /** 该学段下的年级列表（自然顺序）。 */
    /** @return list<string> */
    public function grades(): array
    {
        return match ($this) {
            self::Kindergarten => ['幼儿园小班', '幼儿园中班', '幼儿园大班'],
            self::Primary => ['一年级', '二年级', '三年级', '四年级', '五年级', '六年级'],
            self::Middle => ['初一', '初二', '初三'],
            self::High => ['高一', '高二', '高三'],
        };
    }
}
