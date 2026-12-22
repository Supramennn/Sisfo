<?php

namespace App\Enums;

enum StatusSale: string
{
    case MENUNGGU_STOK = 'MENUNGGU_STOK';
    case SELESAI = 'SELESAI';
    case BATAL = 'BATAL';

    public function label(): string
    {
        return match ($this) {
            self::MENUNGGU_STOK => 'Menunggu stok',
            self::SELESAI => 'Selesai',
            self::BATAL => 'Batal',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::MENUNGGU_STOK => 'badge-warning',
            self::SELESAI => 'badge-success',
            self::BATAL => 'badge-danger',
        };
    }
}
