<?php

namespace App\Domain\Student\Data;

enum ParentRelation: string
{
    case Father = 'father';
    case Mother = 'mother';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Father => '父亲',
            self::Mother => '母亲',
            self::Other => '其他',
        };
    }
}
