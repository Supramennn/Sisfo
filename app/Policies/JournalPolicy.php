<?php

namespace App\Policies;

use App\Enums\Peran;
use App\Models\Journal;
use App\Models\User;

class JournalPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole([Peran::FINANCE, Peran::MANAJER_AKUNTANSI]);
    }

    public function view(User $user, Journal $journal): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->hasAnyRole([Peran::FINANCE, Peran::MANAJER_AKUNTANSI]);
    }

    public function reverse(User $user, Journal $journal): bool
    {
        return $this->create($user);
    }

    public function update(User $user, Journal $journal): bool
    {
        return false;
    }

    public function delete(User $user, Journal $journal): bool
    {
        return false;
    }
}
