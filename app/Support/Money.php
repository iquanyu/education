<?php

namespace App\Support;

/**
 * Decimal money helpers backed by bcmath (scale 2).
 *
 * 资金路径统一入口：对账金额相等判断、折扣、封顶全部走这里（scale 2 精确比较）。
 */
final class Money
{
    /**
     * 统一转 scale 2 数字字符串（bccomp 验证为 numeric-string）。
     *
     * @return numeric-string
     */
    public static function of(float|int|string $amount): string
    {
        return number_format((float) $amount, 2, '.', '');
    }

    public static function multiply(float|int|string $left, float|int|string $right): float
    {
        return (float) bcmul(self::of($left), self::of($right), 2);
    }

    public static function add(float|int|string $left, float|int|string $right): float
    {
        return (float) bcadd(self::of($left), self::of($right), 2);
    }

    public static function subtract(float|int|string $left, float|int|string $right): float
    {
        return (float) bcsub(self::of($left), self::of($right), 2);
    }

    public static function min(float|int|string $left, float|int|string $right): float
    {
        $a = self::of($left);
        $b = self::of($right);

        return bccomp($a, $b, 2) <= 0 ? (float) $a : (float) $b;
    }

    /**
     * Percent discount value as stored (e.g. 85 = 八五折 → charge 85%).
     */
    public static function percentOffAmount(float|int|string $original, float|int|string $discountValue): float
    {
        $rate = bcdiv(bcsub('100', self::of($discountValue), 2), '100', 4);

        return (float) bcmul(self::of($original), $rate, 2);
    }

    public static function round(float|int|string $amount): float
    {
        return (float) self::of($amount);
    }

    public static function divide(float|int|string $left, float|int|string $right): float
    {
        if (bccomp(self::of($right), '0.00', 2) === 0) {
            return 0.0;
        }

        return (float) bcdiv(self::of($left), self::of($right), 2);
    }
}
