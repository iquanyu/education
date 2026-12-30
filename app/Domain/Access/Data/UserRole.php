<?php

namespace App\Domain\Access\Data;

/**
 * 角色枚举（重构方案 §2.5 角色矩阵）。
 *
 * admin：全量；staff：运营全量（含敏感数据）；teacher：教学只读 + 本班范围。
 */
enum UserRole: string
{
    case Admin = 'admin';
    case Staff = 'staff';
    case Teacher = 'teacher';

    public function label(): string
    {
        return match ($this) {
            self::Admin => '管理员',
            self::Staff => '教务',
            self::Teacher => '教师',
        };
    }

    /** 该角色是否可见 PII 全量（admin/staff）。 */
    public function visibleFullPii(): bool
    {
        return $this === self::Admin || $this === self::Staff;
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
