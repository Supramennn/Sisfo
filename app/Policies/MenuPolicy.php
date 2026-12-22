<?php

namespace App\Policies;

use App\Enums\Peran;
use App\Models\Menu;
use App\Models\User;

class MenuPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole(Peran::INVENTORY);
    }

    public function view(User $user, Menu $menu): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->hasRole(Peran::INVENTORY);
    }

    public function update(User $user, Menu $menu): bool
    {
        return $user->hasRole(Peran::INVENTORY);
    }

    public function delete(User $user, Menu $menu): bool
    {
        return false;
    }
}
