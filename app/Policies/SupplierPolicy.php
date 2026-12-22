<?php

namespace App\Policies;

use App\Enums\Peran;
use App\Models\Supplier;
use App\Models\User;

class SupplierPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole(Peran::PURCHASING);
    }

    public function view(User $user, Supplier $supplier): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->hasRole(Peran::PURCHASING);
    }

    public function update(User $user, Supplier $supplier): bool
    {
        return $user->hasRole(Peran::PURCHASING);
    }

    public function delete(User $user, Supplier $supplier): bool
    {
        return $user->hasRole(Peran::PURCHASING);
    }
}
