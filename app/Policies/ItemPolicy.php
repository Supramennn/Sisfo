<?php

namespace App\Policies;

use App\Enums\Peran;
use App\Models\Item;
use App\Models\User;

class ItemPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole([Peran::INVENTORY, Peran::PURCHASING]);
    }

    public function view(User $user, Item $item): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->hasRole(Peran::INVENTORY);
    }

    public function update(User $user, Item $item): bool
    {
        return $user->hasRole(Peran::INVENTORY);
    }

    public function delete(User $user, Item $item): bool
    {
        return $user->hasRole(Peran::INVENTORY);
    }
}
