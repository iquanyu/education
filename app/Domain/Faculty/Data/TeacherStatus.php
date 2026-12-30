<?php

namespace App\Domain\Faculty\Data;

/**
 * 教师状态（active 在职 / inactive 离职）。
 *
 * 跃迁纪律（engineering.md §1）：active → inactive（离职）单向；
 * inactive → active（返聘）允许，走 AssertTransition 白名单。
 */
enum TeacherStatus: string
{
    case Active = 'active';
    case Inactive = 'inactive';

    public function label(): string
    {
        return match ($this) {
            self::Active => '在职',
            self::Inactive => '离职',
        };
    }
}
