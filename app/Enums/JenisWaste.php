<?php

namespace App\Enums;

enum JenisWaste: string
{
    case TRIMMING = 'TRIMMING';
    case KEDALUWARSA = 'KEDALUWARSA';
    case RUSAK = 'RUSAK';
    case KESALAHAN = 'KESALAHAN';

    public function label(): string
    {
        return match ($this) {
            self::TRIMMING => 'Trimming',
            self::KEDALUWARSA => 'Kedaluwarsa',
            self::RUSAK => 'Rusak',
            self::KESALAHAN => 'Kesalahan',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::TRIMMING => 'badge-info',
            self::KEDALUWARSA => 'badge-danger',
            self::RUSAK => 'badge-warning',
            self::KESALAHAN => 'badge-muted',
        };
    }
}
