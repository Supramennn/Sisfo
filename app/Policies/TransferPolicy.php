<?php

namespace App\Policies;

use App\Enums\Peran;
use App\Enums\StatusTransfer;
use App\Models\Transfer;
use App\Models\User;

class TransferPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole(Peran::INVENTORY);
    }

    public function view(User $user, Transfer $transfer): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->hasRole(Peran::INVENTORY);
    }

    public function update(User $user, Transfer $transfer): bool
    {
        return $user->hasRole(Peran::INVENTORY) && $transfer->status === StatusTransfer::DRAFT;
    }

    public function delete(User $user, Transfer $transfer): bool
    {
        return false;
    }

    public function kirim(User $user, Transfer $transfer): bool
    {
        return $user->hasRole(Peran::INVENTORY) && $transfer->status === StatusTransfer::DRAFT;
    }

    public function batalkan(User $user, Transfer $transfer): bool
    {
        return $user->hasRole(Peran::INVENTORY) && $transfer->status === StatusTransfer::DRAFT;
    }

    public function konfirmasi(User $user, Transfer $transfer): bool
    {
        return $user->hasRole(Peran::INVENTORY) && $transfer->status === StatusTransfer::DIKIRIM;
    }
}
