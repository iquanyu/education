<?php

namespace App\Domain\Billing\Data;

/**
 * 课次流水类型（矩阵实体 14：流水 = 事实，余额 ≡ 流水汇总）。
 *
 * opening 补录 / purchase 购买 / consume 考勤消耗 / adjust 调整冲正 /
 * carry 结转 / refund 退费 / expire 过期核销。
 */
enum LedgerType: string
{
    case Opening = 'opening';
    case Purchase = 'purchase';
    case Consume = 'consume';
    case Adjust = 'adjust';
    case Carry = 'carry';
    case Refund = 'refund';
    case Expire = 'expire';

    public function label(): string
    {
        return match ($this) {
            self::Opening => '补录',
            self::Purchase => '购买',
            self::Consume => '消耗',
            self::Adjust => '调整',
            self::Carry => '结转',
            self::Refund => '退费',
            self::Expire => '过期',
        };
    }
}
