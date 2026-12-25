<?php

namespace App\Enums;

enum TipeMutasi: string
{
    case GR = 'GR';
    case TRF_OUT = 'TRF_OUT';
    case TRF_IN = 'TRF_IN';
    case SALE = 'SALE';
    case WASTE = 'WASTE';
    case OPNAME_ADJ = 'OPNAME_ADJ';
    case SALE_RETURN = 'SALE_RETURN';

    public function label(): string
    {
        return match ($this) {
            self::GR => 'Penerimaan',
            self::TRF_OUT => 'Transfer keluar',
            self::TRF_IN => 'Transfer masuk',
            self::SALE => 'Penjualan',
            self::WASTE => 'Waste',
            self::OPNAME_ADJ => 'Penyesuaian opname',
            self::SALE_RETURN => 'Retur penjualan',
        };
    }
}
