<?php

namespace App\Enums;

enum StatusPenerimaan: string
{
    case MENUNGGU_APPROVAL = 'MENUNGGU_APPROVAL';
    case SELESAI = 'SELESAI';
    case DITOLAK = 'DITOLAK';

    public function label(): string
    {
        return match ($this) {
            self::MENUNGGU_APPROVAL => 'Menunggu Persetujuan',
            self::SELESAI => 'Selesai',
            self::DITOLAK => 'Ditolak',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::MENUNGGU_APPROVAL => 'badge-warning',
            self::SELESAI => 'badge-success',
            self::DITOLAK => 'badge-danger',
        };
    }
}
