<?php

namespace App\Enums;

enum ItemKategori: string
{
    case SEAFOOD = 'SEAFOOD';
    case KERING = 'KERING';
    case MINUMAN = 'MINUMAN';

    public function label(): string
    {
        return match ($this) {
            self::SEAFOOD => 'Seafood dan Bahan Segar',
            self::KERING => 'Bahan Kering',
            self::MINUMAN => 'Minuman',
        };
    }
}
