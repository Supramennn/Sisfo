<?php

namespace App\Enums;

enum StatusPurchaseList: string
{
    case DRAFT = 'DRAFT';
    case POSTED = 'POSTED';

    public function badgeClass(): string
    {
        return match ($this) {
            self::DRAFT => 'badge-muted',
            self::POSTED => 'badge-success',
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::DRAFT => 'Draft',
            self::POSTED => 'Posted',
        };
    }
}
