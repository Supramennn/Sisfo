<?php

namespace App\Policies;

use App\Enums\Peran;
use App\Enums\StatusPo;
use App\Models\PurchaseOrder;
use App\Models\User;

class PurchaseOrderPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole([Peran::PURCHASING, Peran::INVENTORY]);
    }

    public function view(User $user, PurchaseOrder $purchaseOrder): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->hasRole(Peran::PURCHASING);
    }

    public function update(User $user, PurchaseOrder $purchaseOrder): bool
    {
        return $user->hasRole(Peran::PURCHASING) && $purchaseOrder->status === StatusPo::DRAFT;
    }

    public function delete(User $user, PurchaseOrder $purchaseOrder): bool
    {
        return false;
    }

    public function kirim(User $user, PurchaseOrder $purchaseOrder): bool
    {
        return $user->hasRole(Peran::PURCHASING) && $purchaseOrder->status === StatusPo::DRAFT;
    }

    public function batalkan(User $user, PurchaseOrder $purchaseOrder): bool
    {
        return $user->hasRole(Peran::PURCHASING)
            && in_array($purchaseOrder->status, [StatusPo::DRAFT, StatusPo::DIKIRIM], true);
    }
}
