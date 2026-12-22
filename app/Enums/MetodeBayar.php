<?php

namespace App\Enums;

enum MetodeBayar: string
{
    case TUNAI = 'TUNAI';
    case KARTU = 'KARTU';
    case QRIS = 'QRIS';

    public function label(): string
    {
        return match ($this) {
            self::TUNAI => 'Tunai',
            self::KARTU => 'Kartu',
            self::QRIS => 'QRIS',
        };
    }
}
