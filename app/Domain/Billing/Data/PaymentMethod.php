<?php

namespace App\Domain\Billing\Data;

/**
 * 支付方式（carry = 课次结转：非现金实收，现金日报单列不计实收）。
 */
enum PaymentMethod: string
{
    case Cash = 'cash';
    case Wechat = 'wechat';
    case Alipay = 'alipay';
    case Bank = 'bank';
    case Carry = 'carry';

    public function label(): string
    {
        return match ($this) {
            self::Cash => '现金',
            self::Wechat => '微信',
            self::Alipay => '支付宝',
            self::Bank => '银行转账',
            self::Carry => '课次结转',
        };
    }

    /**
     * 可实收方式（前台收款下拉；结转不是收款方式，仅由补录/结转流程写入）。
     *
     * @return list<self>
     */
    public static function receivable(): array
    {
        return [self::Cash, self::Wechat, self::Alipay, self::Bank];
    }

    public static function fromLabel(?string $label): ?self
    {
        return collect(self::cases())
            ->first(fn (self $case) => $case->label() === $label);
    }
}
