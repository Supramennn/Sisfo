<?php

namespace App\Policies;

use App\Enums\Peran;
use App\Models\Payment;
use App\Models\User;

class PaymentPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole([Peran::FINANCE, Peran::MANAJER_AKUNTANSI]);
    }

    public function view(User $user, Payment $payment): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->hasRole(Peran::FINANCE);
    }
}
