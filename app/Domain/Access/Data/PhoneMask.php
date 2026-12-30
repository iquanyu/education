<?php

namespace App\Domain\Access\Data;

use Illuminate\Support\Str;

/**
 * 手机号脱敏（engineering.md §3：废除 PhoneMask 散点接线，中央处理）。
 */
final readonly class PhoneMask
{
    public static function mask(?string $phone): ?string
    {
        if ($phone === null || $phone === '') {
            return $phone;
        }

        return Str::mask($phone, '*', 3, 4) ?: $phone;
    }
}
