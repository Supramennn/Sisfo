<?php

namespace App\Enums;

enum SumberJurnal: string
{
    case OTOMATIS = 'OTOMATIS';
    case MANUAL = 'MANUAL';

    public function label(): string
    {
        return match ($this) {
            self::OTOMATIS => 'Otomatis',
            self::MANUAL => 'Manual',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::OTOMATIS => 'badge-success',
            self::MANUAL => 'badge-warning',
        };
    }
}
