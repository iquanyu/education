<?php

namespace App\Domain\Billing\Data;

/**
 * 折扣类型（none/固定减免/百分比；85 = 八五折收 85%）。
 */
enum DiscountType: string
{
    case None = 'none';
    case Fixed = 'fixed';
    case Percent = 'percent';

    public function label(): string
    {
        return match ($this) {
            self::None => '无优惠',
            self::Fixed => '固定减免',
            self::Percent => '折扣',
        };
    }
}
