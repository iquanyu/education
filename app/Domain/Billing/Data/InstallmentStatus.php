<?php

namespace App\Domain\Billing\Data;

/**
 * 月缴分期状态（新仓统一正确拼写 cancelled，ETL 映射老仓 canceled——矩阵清单 #14）。
 */
enum InstallmentStatus: string
{
    case Pending = 'pending';
    case Paid = 'paid';
    case Overdue = 'overdue';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Pending => '待收款',
            self::Paid => '已收款',
            self::Overdue => '已逾期',
            self::Cancelled => '已取消',
        };
    }

    /**
     * 计划是否仍开放（待收/逾期且未取消）。
     */
    public function isOpen(): bool
    {
        return $this === self::Pending || $this === self::Overdue;
    }
}
