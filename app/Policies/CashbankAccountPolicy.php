<?php

namespace App\Policies;

use App\Enums\Peran;
use App\Models\CashbankAccount;
use App\Models\User;

class CashbankAccountPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole([Peran::FINANCE, Peran::MANAJER_AKUNTANSI]);
    }

    public function view(User $user, CashbankAccount $account): bool
    {
        return $this->viewAny($user);
    }
}
