<?php

namespace App\Enums;

enum StatusPo: string
{
    case DRAFT = 'DRAFT';
    case DIKIRIM = 'DIKIRIM';
    case SEBAGIAN = 'SEBAGIAN';
    case SELESAI = 'SELESAI';
    case BATAL = 'BATAL';

    public function badgeClass(): string
    {
        return match ($this) {
            self::DRAFT => 'badge-muted',
            self::DIKIRIM => 'badge-info',
            self::SEBAGIAN => 'badge-warning',
            self::SELESAI => 'badge-success',
            self::BATAL => 'badge-danger',
        };
    }

    public function bisaDiterima(): bool
    {
        return in_array($this, [self::DIKIRIM, self::SEBAGIAN], true);
    }

    public function label(): string
    {
        return match ($this) {
            self::DRAFT => 'Draft',
            self::DIKIRIM => 'Dikirim',
            self::SEBAGIAN => 'Sebagian',
            self::SELESAI => 'Selesai',
            self::BATAL => 'Batal',
        };
    }
}
