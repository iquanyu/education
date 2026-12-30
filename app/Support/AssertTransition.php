<?php

namespace App\Support;

/**
 * 状态跃迁守卫（状态机与影响矩阵 §6 实现纪律：不引状态机库）。
 *
 * 每个动作服务定义 allowedTransitions 常量，执行前调 assertTransition；
 * 非法跃迁在服务层被拒绝，配合测试覆盖（矩阵 §5）。
 */
final class AssertTransition
{
    /**
     * @template T of \UnitEnum|string
     *
     * @param  array<int, T>  $allowedTransitions  形如 ['active->inactive', ...] 的跃迁白名单
     */
    public static function assert(array $allowedTransitions, \UnitEnum|string $from, \UnitEnum|string $to): void
    {
        $key = self::key($from).'->'.self::key($to);

        if (! in_array($key, $allowedTransitions, true)) {
            throw new \InvalidArgumentException("非法状态跃迁：{$key}");
        }
    }

    private static function key(\UnitEnum|string $value): string
    {
        return $value instanceof \BackedEnum
            ? (string) $value->value
            : ($value instanceof \UnitEnum ? $value->name : $value);
    }
}
