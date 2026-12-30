<?php

namespace App\Domain\Student\Data;

enum StudentSource: string
{
    case Referral = 'referral';
    case Promotion = 'promotion';
    case Online = 'online';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Referral => '转介绍',
            self::Promotion => '地推',
            self::Online => '网络',
            self::Other => '其他',
        };
    }
}
