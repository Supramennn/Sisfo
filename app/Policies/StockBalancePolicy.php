<?php

namespace App\Policies;

use App\Enums\Peran;
use App\Models\StockBalance;
use App\Models\User;

class StockBalancePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole([Peran::INVENTORY, Peran::PURCHASING]);
    }

    public function view(User $user, StockBalance $stockBalance): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, StockBalance $stockBalance): bool
    {
        return false;
    }

    public function delete(User $user, StockBalance $stockBalance): bool
    {
        return false;
    }
}
