<?php

namespace App\Policies;

use App\Enums\Peran;
use App\Enums\StatusPurchaseList;
use App\Models\PurchaseList;
use App\Models\User;

class PurchaseListPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole(Peran::PURCHASING);
    }

    public function view(User $user, PurchaseList $purchaseList): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->hasRole(Peran::PURCHASING);
    }

    public function update(User $user, PurchaseList $purchaseList): bool
    {
        return $user->hasRole(Peran::PURCHASING)
            && $purchaseList->status === StatusPurchaseList::DRAFT;
    }

    public function delete(User $user, PurchaseList $purchaseList): bool
    {
        return false;
    }

    public function posting(User $user, PurchaseList $purchaseList): bool
    {
        return $this->update($user, $purchaseList);
    }
}
