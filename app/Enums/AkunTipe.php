<?php

namespace App\Enums;

enum AkunTipe: string
{
    case ASET = 'ASET';
    case KEWAJIBAN = 'KEWAJIBAN';
    case EKUITAS = 'EKUITAS';
    case PENDAPATAN = 'PENDAPATAN';
    case BEBAN = 'BEBAN';

    public function label(): string
    {
        return match ($this) {
            self::ASET => 'Aset',
            self::KEWAJIBAN => 'Kewajiban',
            self::EKUITAS => 'Ekuitas',
            self::PENDAPATAN => 'Pendapatan',
            self::BEBAN => 'Beban',
        };
    }
}
