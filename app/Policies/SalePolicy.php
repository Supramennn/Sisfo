<?php

namespace App\Policies;

use App\Enums\Peran;
use App\Enums\StatusSale;
use App\Models\Sale;
use App\Models\User;
use Carbon\CarbonImmutable;

class SalePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole([Peran::SALES, Peran::INVENTORY]);
    }

    public function view(User $user, Sale $sale): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->hasRole(Peran::SALES);
    }

    public function update(User $user, Sale $sale): bool
    {
        return false;
    }

    public function delete(User $user, Sale $sale): bool
    {
        return false;
    }

    public function setujuiStok(User $user, Sale $sale): bool
    {
        return $user->hasRole(Peran::INVENTORY)
            && $sale->status === StatusSale::MENUNGGU_STOK;
    }

    public function tolakStok(User $user, Sale $sale): bool
    {
        return $user->hasRole(Peran::INVENTORY)
            && $sale->status === StatusSale::MENUNGGU_STOK;
    }

    public function koreksi(User $user, Sale $sale): bool
    {
        if ($user->hasRole(Peran::MANAJER_AKUNTANSI)) {
            return true;
        }

        return $user->hasRole(Peran::SALES)
            && $sale->tgl->toDateString() === CarbonImmutable::now()->toDateString();
    }
}
