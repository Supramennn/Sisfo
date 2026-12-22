<?php

namespace App\Enums;

enum JenisMenu: string
{
    case PAKET = 'PAKET';
    case ALA_CARTE = 'ALA_CARTE';
    case MINUMAN = 'MINUMAN';

    public function label(): string
    {
        return match ($this) {
            self::PAKET => 'Paket Omakase',
            self::ALA_CARTE => 'A la carte',
            self::MINUMAN => 'Minuman',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::PAKET => 'badge-info',
            self::ALA_CARTE => 'badge-muted',
            self::MINUMAN => 'badge-success',
        };
    }
}
