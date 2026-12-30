<?php

namespace App\Domain\Billing\Data;

/**
 * 缴费单状态（矩阵清单 #18：收敛为三值，无 overdue 死枚举——
 * 逾期语义统一由月缴分期承载，杜绝双真相源）。
 */
enum PaymentStatus: string
{
    case Pending = 'pending';
    case Paid = 'paid';
    case Refunded = 'refunded';

    public function label(): string
    {
        return match ($this) {
            self::Pending => '待收款',
            self::Paid => '已收款',
            self::Refunded => '已退费',
        };
    }
}
