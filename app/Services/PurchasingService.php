<?php

namespace App\Services;

use App\Enums\StatusPo;
use App\Models\Item;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Support\Desimal;
use App\Support\NomorDokumen;
use App\Support\Uang;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class PurchasingService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function simpanDraft(array $data, ?PurchaseOrder $po = null): PurchaseOrder
    {
        return DB::transaction(function () use ($data, $po) {
            $existing = $po
                ? PurchaseOrder::query()->lockForUpdate()->findOrFail($po->id_po)
                : null;

            if ($existing && $existing->status !== StatusPo::DRAFT) {
                throw new DomainException('PO yang sudah dikirim tidak dapat diubah.');
            }

            $idSupplier = (int) ($data['id_supplier'] ?? 0);
            if (! Supplier::query()->whereKey($idSupplier)->exists()) {
                throw new InvalidArgumentException('Supplier tidak ditemukan.');
            }

            try {
                $tglPo = CarbonImmutable::parse((string) ($data['tgl_po'] ?? ''))->toDateString();
                $tglDibutuhkan = CarbonImmutable::parse((string) ($data['tgl_dibutuhkan'] ?? ''))->toDateString();
            } catch (\Throwable) {
                throw new InvalidArgumentException('Tanggal PO atau tanggal dibutuhkan tidak valid.');
            }

            if ($tglDibutuhkan < $tglPo) {
                throw new InvalidArgumentException('Tanggal dibutuhkan tidak boleh sebelum tanggal PO.');
            }

            $baris = $data['items'] ?? [];
            if (! is_array($baris) || $baris === []) {
                throw new InvalidArgumentException('PO harus memiliki minimal satu item.');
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

                $subtotal = Uang::kali($qty, $harga);
                $total = Uang::tambah($total, $subtotal);

                $itemTersimpan[] = [
                    'id_item' => $id,
                    'qty' => $qty,
                    'harga' => $harga,
                    'subtotal' => $subtotal,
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
                    'tgl_po' => $tglPo,
                    'tgl_dibutuhkan' => $tglDibutuhkan,
                    'total' => $total,
                ]);

                $existing->items()->delete();

                foreach ($itemTersimpan as $row) {
                    $existing->items()->create($row);
                }

                return $existing->fresh(['items.item', 'supplier', 'user']);
            }

            $idUser = (int) ($data['id_user'] ?? Auth::id());
            if ($idUser <= 0) {
                throw new InvalidArgumentException('Pengguna pembuat PO tidak diketahui.');
            }

            $order = PurchaseOrder::create([
                'no_po' => NomorDokumen::berikutnya('PO', 'purchase_orders', 'no_po', 'tgl_po', $tglPo),
                'id_supplier' => $idSupplier,
                'id_user' => $idUser,
                'tgl_po' => $tglPo,
                'tgl_dibutuhkan' => $tglDibutuhkan,
                'status' => StatusPo::DRAFT->value,
                'total' => $total,
            ]);

            foreach ($itemTersimpan as $row) {
                $order->items()->create($row);
            }

            return $order->fresh(['items.item', 'supplier', 'user']);
        });
    }

    public function kirim(PurchaseOrder $po): PurchaseOrder
    {
        return DB::transaction(function () use ($po) {
            $fresh = PurchaseOrder::query()->lockForUpdate()->findOrFail($po->id_po);

            if ($fresh->status !== StatusPo::DRAFT) {
                throw new DomainException('Hanya PO berstatus DRAFT yang dapat dikirim.');
            }

            if (! $fresh->items()->exists()) {
                throw new DomainException('PO tanpa item tidak dapat dikirim.');
            }

            $fresh->update(['status' => StatusPo::DIKIRIM->value]);

            return $fresh;
        });
    }

    public function batalkan(PurchaseOrder $po): PurchaseOrder
    {
        return DB::transaction(function () use ($po) {
            $fresh = PurchaseOrder::query()->lockForUpdate()->findOrFail($po->id_po);

            if (! in_array($fresh->status, [StatusPo::DRAFT, StatusPo::DIKIRIM], true)) {
                throw new DomainException('PO hanya dapat dibatalkan saat berstatus DRAFT atau DIKIRIM.');
            }

            if ($fresh->receipts()->exists()) {
                throw new DomainException('PO yang sudah memiliki penerimaan tidak dapat dibatalkan.');
            }

            $fresh->update(['status' => StatusPo::BATAL->value]);

            return $fresh;
        });
    }
}
