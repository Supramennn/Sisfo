<?php

namespace App\Policies;

use App\Enums\Peran;
use App\Models\User;

class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole(Peran::MANAJER_AKUNTANSI);
    }

    public function view(User $user, User $model): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->hasRole(Peran::MANAJER_AKUNTANSI);
    }

    public function update(User $user, User $model): bool
    {
        return $user->hasRole(Peran::MANAJER_AKUNTANSI);
    }
}
