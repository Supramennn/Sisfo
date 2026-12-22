<?php

namespace App\Policies;

use App\Enums\Peran;
use App\Models\Account;
use App\Models\User;

class AccountPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole([Peran::FINANCE, Peran::MANAJER_AKUNTANSI]);
    }

    public function view(User $user, Account $account): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->hasRole(Peran::MANAJER_AKUNTANSI);
    }

    public function update(User $user, Account $account): bool
    {
        return $user->hasRole(Peran::MANAJER_AKUNTANSI);
    }

    public function delete(User $user, Account $account): bool
    {
        return $user->hasRole(Peran::MANAJER_AKUNTANSI);
    }
}
