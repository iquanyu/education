<?php

namespace App\Domain\Student\Data;

enum Gender: string
{
    case Male = 'male';
    case Female = 'female';

    public function label(): string
    {
        return match ($this) {
            self::Male => '男',
            self::Female => '女',
        };
    }
}
