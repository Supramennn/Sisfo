<?php

namespace App\Policies;

use App\Enums\Peran;
use App\Models\Measurement;
use App\Models\User;

class MeasurementPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole([Peran::INVENTORY, Peran::MANAJER_AKUNTANSI]);
    }

    public function view(User $user, Measurement $measurement): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->hasRole(Peran::INVENTORY);
    }

    public function update(User $user, Measurement $measurement): bool
    {
        return $user->hasRole(Peran::INVENTORY);
    }

    public function delete(User $user, Measurement $measurement): bool
    {
        return $user->hasRole(Peran::INVENTORY);
    }
}
