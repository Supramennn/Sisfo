<?php

namespace App\Enums;

enum StatusTransfer: string
{
    case DRAFT = 'DRAFT';
    case DIKIRIM = 'DIKIRIM';
    case SELESAI = 'SELESAI';
    case BATAL = 'BATAL';

    public function badgeClass(): string
    {
        return match ($this) {
            self::DRAFT => 'badge-muted',
            self::DIKIRIM => 'badge-info',
            self::SELESAI => 'badge-success',
            self::BATAL => 'badge-danger',
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::DRAFT => 'Draft',
            self::DIKIRIM => 'Dikirim',
            self::SELESAI => 'Selesai',
            self::BATAL => 'Batal',
        };
    }
}
