<?php

namespace App\Policies;

use App\Enums\Peran;
use App\Models\User;

class LaporanPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole([Peran::FINANCE, Peran::MANAJER_AKUNTANSI]);
    }

    public function export(User $user): bool
    {
        return $this->viewAny($user);
    }
}
