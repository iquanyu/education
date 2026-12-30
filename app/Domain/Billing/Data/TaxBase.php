<?php

namespace App\Domain\Billing\Data;

/**
 * 折扣计税基数（计费口径 §4 两种税基）。
 *
 * list_price = 课程挂牌基数（整包 × 单价，不管收费日）；
 * receivable = 本次锚点应收基数（anchorQuote original_amount）。
 */
enum TaxBase: string
{
    case ListPrice = 'list_price';
    case Receivable = 'receivable';

    public function label(): string
    {
        return match ($this) {
            self::ListPrice => '按课程标价',
            self::Receivable => '按本次应收',
        };
    }
}
