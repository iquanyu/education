<?php

namespace App\Domain\Billing\Data;

/**
 * 退费凭证来源（结课余额退款无源缴费单，payment_id=null）。
 */
enum RefundSourceType: string
{
    case Payment = 'payment';
    case CourseFinishBalance = 'course_finish_balance';

    public function label(): string
    {
        return match ($this) {
            self::Payment => '缴费退费',
            self::CourseFinishBalance => '结课余额退款',
        };
    }
}
