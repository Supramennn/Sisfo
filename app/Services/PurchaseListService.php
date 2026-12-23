<?php

namespace App\Services;

use App\Enums\StatusPurchaseList;
use App\Models\Item;
use App\Models\PurchaseList;
use App\Models\Supplier;
use App\Support\Desimal;
use App\Support\NomorDokumen;
use App\Support\Uang;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class PurchaseListService
{
    public function __construct(private readonly PurchasingService $purchasing) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function simpanDraft(array $data, ?PurchaseList $list = null): PurchaseList
    {
        return DB::transaction(function () use ($data, $list) {
            $existing = $list
                ? PurchaseList::query()->lockForUpdate()->findOrFail($list->id_purchase_list)
                : null;

            if ($existing && $existing->status !== StatusPurchaseList::DRAFT) {
                throw new DomainException('Purchase list yang sudah diposting tidak dapat diubah.');
            }

            $idSupplier = (int) ($data['id_supplier'] ?? 0);
            if (! Supplier::query()->whereKey($idSupplier)->exists()) {
                throw new InvalidArgumentException('Supplier tidak ditemukan.');
            }

            try {
                $tgl = CarbonImmutable::parse((string) ($data['tgl'] ?? ''))->toDateString();
            } catch (\Throwable) {
                throw new InvalidArgumentException('Tanggal purchase list tidak valid.');
            }

            $catatan = trim((string) ($data['catatan'] ?? ''));
            if (mb_strlen($catatan) > 255) {
                throw new InvalidArgumentException('Catatan purchase list maksimal 255 karakter.');
            }

            $baris = $data['items'] ?? [];
            if (! is_array($baris) || $baris === []) {
                throw new InvalidArgumentException('Purchase list harus memiliki minimal satu item.');
            }

            $idItem = [];
            $itemTersimpan = [];
            $total = '0.00';

            foreach ($baris as $row) {
                $id = (int) ($row['id_item'] ?? 0);
                if ($id <= 0 || in_array($id, $idItem, true)) {
                    throw new InvalidArgumentException('Item tidak valid atau dipilih lebih dari sekali.');
                }
                $idItem[] = $id;

                $qty = Desimal::normalisasi($row['qty'] ?? '0', 'Qty item', 3);
                $harga = Desimal::normalisasi($row['harga'] ?? '0', 'Harga item', 2);

                if (bccomp($qty, '0', 3) !== 1) {
                    throw new InvalidArgumentException('Qty item harus lebih dari 0.');
                }
                if (bccomp($harga, '0', 2) !== 1) {
                    throw new InvalidArgumentException('Harga item harus lebih dari 0.');
                }

                $catatanBaris = trim((string) ($row['catatan'] ?? ''));
                if (mb_strlen($catatanBaris) > 255) {
                    throw new InvalidArgumentException('Catatan item maksimal 255 karakter.');
                }

                $subtotal = Uang::kali($qty, $harga);
                $total = Uang::tambah($total, $subtotal);

                $itemTersimpan[] = [
                    'id_item' => $id,
                    'qty' => $qty,
                    'harga' => $harga,
                    'subtotal' => $subtotal,
                    'catatan' => $catatanBaris !== '' ? $catatanBaris : null,
                ];
            }

            $jumlahItemAktif = Item::query()
                ->whereIn('id_item', $idItem)
                ->where('aktif', true)
                ->count();

            if ($jumlahItemAktif !== count($idItem)) {
                throw new InvalidArgumentException('Item yang dipilih tidak ditemukan atau nonaktif.');
            }

            if ($existing) {
                $existing->update([
                    'id_supplier' => $idSupplier,
                    'tgl' => $tgl,
                    'catatan' => $catatan !== '' ? $catatan : null,
                    'total' => $total,
                ]);

                $existing->items()->delete();

                foreach ($itemTersimpan as $row) {
                    $existing->items()->create($row);
                }

                return $existing->fresh(['items.item', 'supplier', 'user', 'po']);
            }

            $idUser = (int) ($data['id_user'] ?? Auth::id());
            if ($idUser <= 0) {
                throw new InvalidArgumentException('Pengguna pembuat purchase list tidak diketahui.');
            }

            $purchaseList = PurchaseList::create([
                'no_list' => NomorDokumen::berikutnya('PL', 'purchase_lists', 'no_list', 'tgl', $tgl),
                'tgl' => $tgl,
                'id_supplier' => $idSupplier,
                'id_user' => $idUser,
                'catatan' => $catatan !== '' ? $catatan : null,
                'status' => StatusPurchaseList::DRAFT->value,
                'total' => $total,
            ]);

            foreach ($itemTersimpan as $row) {
                $purchaseList->items()->create($row);
            }

            return $purchaseList->fresh(['items.item', 'supplier', 'user', 'po']);
        });
    }

    public function posting(PurchaseList $list): PurchaseList
    {
        return DB::transaction(function () use ($list) {
            $fresh = PurchaseList::query()
                ->lockForUpdate()
                ->with('items')
                ->findOrFail($list->id_purchase_list);

            if ($fresh->status !== StatusPurchaseList::DRAFT) {
                throw new DomainException('Hanya purchase list berstatus DRAFT yang dapat diposting.');
            }

            if ($fresh->items->isEmpty()) {
                throw new DomainException('Purchase list tanpa item tidak dapat diposting.');
            }

            $tgl = $fresh->tgl->toDateString();

            $po = $this->purchasing->simpanDraft([
                'id_supplier' => $fresh->id_supplier,
                'id_user' => $fresh->id_user,
                'tgl_po' => $tgl,
                'tgl_dibutuhkan' => $tgl,
                'items' => $fresh->items->map(fn ($item) => [
                    'id_item' => $item->id_item,
                    'qty' => (string) $item->qty,
                    'harga' => (string) $item->harga,
                ])->all(),
            ]);

            $fresh->update([
                'status' => StatusPurchaseList::POSTED->value,
                'id_po' => $po->id_po,
                'tgl_posting' => CarbonImmutable::now()->toDateString(),
            ]);

            return $fresh->fresh(['items.item', 'supplier', 'user', 'po']);
        });
    }

    public function post(PurchaseList $list): PurchaseList
    {
        return $this->posting($list);
    }
}
