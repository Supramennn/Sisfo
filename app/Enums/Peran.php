<?php

namespace App\Enums;

enum Peran: string
{
    case INVENTORY = 'Inventory';
    case PURCHASING = 'Purchasing';
    case SALES = 'Sales';
    case FINANCE = 'Finance';
    case MANAJER_AKUNTANSI = 'Manajer Accounting';
}
