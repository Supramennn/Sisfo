<?php

namespace App\Policies;

use App\Enums\Peran;
use App\Enums\StatusPenerimaan;
use App\Models\GoodsReceipt;
use App\Models\User;

class GoodsReceiptPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole([
            Peran::INVENTORY,
            Peran::PURCHASING,
            Peran::FINANCE,
            Peran::MANAJER_AKUNTANSI,
        ]);
    }

    public function view(User $user, GoodsReceipt $goodsReceipt): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->hasRole(Peran::INVENTORY);
    }

    public function update(User $user, GoodsReceipt $goodsReceipt): bool
    {
        return false;
    }

    public function delete(User $user, GoodsReceipt $goodsReceipt): bool
    {
        return false;
    }

    public function setujui(User $user, GoodsReceipt $goodsReceipt): bool
    {
        return $user->hasRole(Peran::MANAJER_AKUNTANSI)
            && $goodsReceipt->status === StatusPenerimaan::MENUNGGU_APPROVAL;
    }

    public function tolak(User $user, GoodsReceipt $goodsReceipt): bool
    {
        return $user->hasRole(Peran::MANAJER_AKUNTANSI)
            && $goodsReceipt->status === StatusPenerimaan::MENUNGGU_APPROVAL;
    }

    public function unggahBukti(User $user, GoodsReceipt $goodsReceipt): bool
    {
        return $user->hasRole(Peran::INVENTORY);
    }

    public function hapusBukti(User $user, GoodsReceipt $goodsReceipt): bool
    {
        return $user->hasRole(Peran::INVENTORY);
    }

    public function lihatBukti(User $user, GoodsReceipt $goodsReceipt): bool
    {
        return $this->viewAny($user);
    }
}
