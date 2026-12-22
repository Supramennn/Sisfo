<?php

namespace App\Policies;

use App\Enums\Peran;
use App\Models\User;
use App\Models\Warehouse;

class WarehousePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole([Peran::INVENTORY, Peran::PURCHASING, Peran::MANAJER_AKUNTANSI]);
    }

    public function view(User $user, Warehouse $warehouse): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->hasRole(Peran::MANAJER_AKUNTANSI);
    }

    public function update(User $user, Warehouse $warehouse): bool
    {
        return $user->hasRole(Peran::MANAJER_AKUNTANSI);
    }

    public function delete(User $user, Warehouse $warehouse): bool
    {
        return $user->hasRole(Peran::MANAJER_AKUNTANSI);
    }
}
