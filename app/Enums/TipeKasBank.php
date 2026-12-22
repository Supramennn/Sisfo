<?php

namespace App\Enums;

enum TipeKasBank: string
{
    case KAS = 'KAS';
    case BANK = 'BANK';

    public function label(): string
    {
        return match ($this) {
            self::KAS => 'Kas',
            self::BANK => 'Bank',
        };
    }
}
