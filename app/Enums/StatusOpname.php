<?php

namespace App\Enums;

enum StatusOpname: string
{
    case DRAFT = 'DRAFT';
    case MENUNGGU_APPROVAL = 'MENUNGGU_APPROVAL';
    case SELESAI = 'SELESAI';

    public function badgeClass(): string
    {
        return match ($this) {
            self::DRAFT => 'badge-muted',
            self::MENUNGGU_APPROVAL => 'badge-warning',
            self::SELESAI => 'badge-success',
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::DRAFT => 'Draft',
            self::MENUNGGU_APPROVAL => 'Menunggu persetujuan',
            self::SELESAI => 'Selesai',
        };
    }
}
