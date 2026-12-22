<?php

namespace App\Enums;

enum StatusBayar: string
{
    case BELUM_LUNAS = 'BELUM_LUNAS';
    case LUNAS = 'LUNAS';

    public function label(): string
    {
        return match ($this) {
            self::BELUM_LUNAS => 'Belum lunas',
            self::LUNAS => 'Lunas',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::BELUM_LUNAS => 'badge-warning',
            self::LUNAS => 'badge-success',
        };
    }
}
