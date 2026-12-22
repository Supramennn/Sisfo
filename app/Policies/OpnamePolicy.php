<?php

namespace App\Policies;

use App\Enums\Peran;
use App\Enums\StatusOpname;
use App\Models\Opname;
use App\Models\User;

class OpnamePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole([Peran::INVENTORY, Peran::MANAJER_AKUNTANSI]);
    }

    public function view(User $user, Opname $opname): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->hasRole(Peran::INVENTORY);
    }

    public function update(User $user, Opname $opname): bool
    {
        return $user->hasRole(Peran::INVENTORY) && $opname->status === StatusOpname::DRAFT;
    }

    public function delete(User $user, Opname $opname): bool
    {
        return false;
    }

    public function ajukan(User $user, Opname $opname): bool
    {
        return $user->hasRole(Peran::INVENTORY) && $opname->status === StatusOpname::DRAFT;
    }

    public function setujui(User $user, Opname $opname): bool
    {
        return $user->hasRole(Peran::MANAJER_AKUNTANSI) && $opname->status === StatusOpname::MENUNGGU_APPROVAL;
    }

    public function tolak(User $user, Opname $opname): bool
    {
        return $user->hasRole(Peran::MANAJER_AKUNTANSI) && $opname->status === StatusOpname::MENUNGGU_APPROVAL;
    }
}
