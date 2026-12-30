<?php

namespace App\Domain\Student\Data;

/**
 * 学员四标签（状态机与影响矩阵 §1：纯推导，不落库）。
 *
 * 推导规则（2026-12-25 拍板）：
 * - 在读（Enrolled）= 存在 active 报名
 * - 已结课未离校（FinishedNotLeft）= 有历史报名但无 active 报名且无离校快照
 * - 离校（Left）= 存在离校快照且无 active 报名
 * - 未成单（NoEnrollment）= 无任何报名
 */
enum StudentTag: string
{
    case Enrolled = 'enrolled';
    case FinishedNotLeft = 'finished_not_left';
    case Left = 'left';
    case NoEnrollment = 'no_enrollment';

    public function label(): string
    {
        return match ($this) {
            self::Enrolled => '在读',
            self::FinishedNotLeft => '已结课未离校',
            self::Left => '离校',
            self::NoEnrollment => '未成单',
        };
    }

    /** 列表徽章色（shadcn 语义色，前端映射 tailwind class）。 */
    public function badgeClass(): string
    {
        return match ($this) {
            self::Enrolled => 'bg-emerald-100 text-emerald-700',
            self::FinishedNotLeft => 'bg-amber-100 text-amber-700',
            self::Left => 'bg-muted text-muted-foreground',
            self::NoEnrollment => 'bg-sky-100 text-sky-700',
        };
    }
}
