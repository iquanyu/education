<?php

namespace App\Domain\Enrollment\Data;

/**
 * 缴费状态（老仓口径保留；计费 Phase 4 接线后由账务驱动流转）。
 */
enum PaymentStatus: string
{
    case Trial = 'trial';
    case PendingPayment = 'pending_payment';
    case Paid = 'paid';
    case Overdue = 'overdue';

    public function label(): string
    {
        return match ($this) {
            self::Trial => '试听',
            self::PendingPayment => '待缴费',
            self::Paid => '已缴费',
            self::Overdue => '欠费',
        };
    }
}
