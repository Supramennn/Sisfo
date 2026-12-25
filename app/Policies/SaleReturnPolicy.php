<?php

namespace App\Policies;

use App\Enums\Peran;
use App\Models\SaleReturn;
use App\Models\User;

class SaleReturnPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole([Peran::SALES, Peran::MANAJER_AKUNTANSI]);
    }

    public function view(User $user, SaleReturn $saleReturn): bool
    {
        return $this->viewAny($user);
    }
}
