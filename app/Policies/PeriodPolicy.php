<?php

namespace App\Policies;

use App\Enums\Peran;
use App\Models\Period;
use App\Models\User;

class PeriodPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole([Peran::FINANCE, Peran::MANAJER_AKUNTANSI]);
    }

    public function view(User $user, Period $period): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->hasRole(Peran::MANAJER_AKUNTANSI);
    }

    public function update(User $user, Period $period): bool
    {
        return $user->hasRole(Peran::MANAJER_AKUNTANSI);
    }
}
