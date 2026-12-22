<?php

namespace App\Policies;

use App\Enums\Peran;
use App\Models\User;
use App\Models\Waste;

class WastePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole(Peran::INVENTORY);
    }

    public function view(User $user, Waste $waste): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->hasRole(Peran::INVENTORY);
    }

    public function update(User $user, Waste $waste): bool
    {
        return false;
    }

    public function delete(User $user, Waste $waste): bool
    {
        return false;
    }
}
