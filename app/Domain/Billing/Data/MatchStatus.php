<?php

namespace App\Domain\Billing\Data;

/**
 * 对账流水行匹配状态。
 */
enum MatchStatus: string
{
    case Unmatched = 'unmatched';
    case Matched = 'matched';
    case Ignored = 'ignored';

    public function label(): string
    {
        return match ($this) {
            self::Unmatched => '未匹配',
            self::Matched => '已匹配',
            self::Ignored => '已忽略',
        };
    }
}
