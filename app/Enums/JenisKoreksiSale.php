<?php

namespace App\Enums;

enum JenisKoreksiSale: string
{
    case VOID = 'VOID';
    case RETUR = 'RETUR';

    public function label(): string
    {
        return match ($this) {
            self::VOID => 'Void penuh',
            self::RETUR => 'Retur sebagian',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::VOID => 'badge-danger',
            self::RETUR => 'badge-warning',
        };
    }
}
