<?php

namespace App\Domain\Billing\Data;

/**
 * 计费口径（矩阵实体 8：落库后不可变）。
 *
 * full = 一次缴清（anchorQuote 锚点报价）；
 * lessons = 购买课次（N 节直收，不跑锚点）；
 * monthly = 月缴（自然月到课 × 单价，按月收款）。
 */
enum BillingMode: string
{
    case Full = 'full';
    case Lessons = 'lessons';
    case Monthly = 'monthly';

    public function label(): string
    {
        return match ($this) {
            self::Full => '一次缴清',
            self::Lessons => '购买课次',
            self::Monthly => '月缴',
        };
    }
}
