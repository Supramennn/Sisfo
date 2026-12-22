<?php

namespace App\Services;

use App\Enums\StatusTransfer;
use App\Enums\TipeMutasi;
use App\Models\Batch;
use App\Models\Item;
use App\Models\Transfer;
use App\Models\User;
use App\Models\Warehouse;
use App\Support\Desimal;
use App\Support\NomorDokumen;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class TransferService
{
    public function __construct(private readonly InventoryService $inventory) {}

    /**
     * Baris draf dialokasikan FEFO per item agar batch terdekat kedaluwarsa keluar lebih dulu.
     *
     * @param  array<string, mixed>  $data
     */
    public function simpanDraft(array $data, ?Transfer $transfer = null): Transfer
    {
        return DB::transaction(function () use ($data, $transfer) {
            $existing = $transfer
                ? Transfer::query()->lockForUpdate()->findOrFail($transfer->id_transfer)
                : null;

            if ($existing && $existing->status !== StatusTransfer::DRAFT) {
                throw new DomainException('Transfer yang sudah dikirim tidak dapat diubah.');
            }

            try {
                $tgl = CarbonImmutable::parse((string) ($data['tgl'] ?? ''));
            } catch (\Throwable) {
                throw new InvalidArgumentException('Tanggal transfer tidak valid.');
            }

            $this->inventory->pastikanPeriodeBuka($tgl, 'Transfer stok');

            $idAsal = (int) ($data['wh_asal'] ?? 0);
            $idTujuan = (int) ($data['wh_tujuan'] ?? 0);

            $asal = Warehouse::query()->find($idAsal);
            $tujuan = Warehouse::query()->find($idTujuan);

            if (! $asal || ! $tujuan) {
                throw new InvalidArgumentException('Lokasi asal atau tujuan tidak ditemukan.');
            }

            if ($idAsal === $idTujuan) {
                throw new InvalidArgumentException('Lokasi asal dan tujuan harus berbeda.');
            }

            $idUser = (int) ($data['id_user'] ?? Auth::id());
            if ($idUser <= 0 || ! User::query()->whereKey($idUser)->exists()) {
                throw new InvalidArgumentException('Pengguna pembuat transfer tidak ditemukan.');
            }

            $inputItems = $data['items'] ?? [];
            if (! is_array($inputItems) || $inputItems === []) {
                throw new InvalidArgumentException('Isi minimal satu item yang akan ditransfer.');
            }

            $idItemTerpakai = [];
            $baris = [];

            foreach ($inputItems as $line) {
                $idItem = (int) ($line['id_item'] ?? 0);

                if ($idItem <= 0 || ! Item::query()->whereKey($idItem)->exists()) {
                    throw new InvalidArgumentException('Item transfer tidak ditemukan.');
                }

                if (isset($idItemTerpakai[$idItem])) {
                    throw new InvalidArgumentException('Item yang sama tidak boleh muncul lebih dari sekali dalam satu transfer.');
                }
                $idItemTerpakai[$idItem] = true;

                $qty = Desimal::normalisasi($line['qty'] ?? '0', 'Qty transfer', 3);
                if (bccomp($qty, '0', 3) !== 1) {
                    throw new InvalidArgumentException('Qty transfer harus lebih dari 0.');
                }

                foreach ($this->inventory->alokasiFefo($idAsal, $idItem, $qty) as $alokasi) {
                    $baris[] = [
                        'id_batch' => $alokasi['id_batch'],
                        'qty_kirim' => $alokasi['qty'],
                        'qty_terima' => '0.000',
                        'alasan_selisih' => null,
                    ];
                }
            }

            if ($existing) {
                $existing->items->each->delete();
                $existing->update([
                    'wh_asal' => $idAsal,
                    'wh_tujuan' => $idTujuan,
                    'tgl' => $tgl->toDateString(),
                ]);
                $transfer = $existing;
            } else {
                $transfer = Transfer::create([
                    'no_transfer' => NomorDokumen::berikutnya('TRF', 'transfers', 'no_transfer', 'tgl', $tgl->toDateString()),
                    'wh_asal' => $idAsal,
                    'wh_tujuan' => $idTujuan,
                    'id_user' => $idUser,
                    'tgl' => $tgl->toDateString(),
                    'status' => StatusTransfer::DRAFT->value,
                ]);
            }

            foreach ($baris as $line) {
                $transfer->items()->create($line);
            }

            return $transfer->fresh(['items.batch.item', 'warehouseAsal', 'warehouseTujuan', 'user']);
        });
    }

    public function kirim(Transfer $transfer): Transfer
    {
        return DB::transaction(function () use ($transfer) {
            $data = Transfer::query()
                ->lockForUpdate()
                ->with(['items.batch'])
                ->findOrFail($transfer->id_transfer);

            if ($data->status !== StatusTransfer::DRAFT) {
                throw new DomainException('Hanya transfer berstatus DRAFT yang dapat dikirim.');
            }

            if ($data->items->isEmpty()) {
                throw new DomainException('Transfer tidak memiliki item untuk dikirim.');
            }

            $tgl = CarbonImmutable::parse($data->tgl);
            $this->inventory->pastikanPeriodeBuka($tgl, 'Transfer stok');

            $hariIni = CarbonImmutable::now()->toDateString();

            foreach ($data->items as $line) {
                $batch = Batch::query()->lockForUpdate()->find($line->id_batch);

                if (! $batch) {
                    throw new DomainException('Batch pada transfer tidak ditemukan.');
                }

                if ($batch->tgl_kedaluwarsa->toDateString() < $hariIni) {
                    throw new DomainException("Batch {$batch->no_batch} sudah kedaluwarsa dan tidak dapat dikirim.");
                }

                $qtyKirim = (string) $line->qty_kirim;
                $this->inventory->kurangiStok($data->wh_asal, $batch->id_batch, $qtyKirim);
                $this->inventory->catatMutasi(
                    $tgl->toDateString(),
                    $batch->id_item,
                    $batch->id_batch,
                    $data->wh_asal,
                    TipeMutasi::TRF_OUT,
                    '-'.$qtyKirim,
                    $this->inventory->nilaiMutasi('-'.$qtyKirim, (string) $batch->harga_satuan),
                    'TRF',
                    $data->id_transfer,
                );
            }

            $data->update(['status' => StatusTransfer::DIKIRIM->value]);

            return $data->fresh(['items.batch.item', 'warehouseAsal', 'warehouseTujuan', 'user']);
        });
    }

    /**
     * @param  array<int|string, mixed>  $qtyTerimaPerBaris  kunci id_trf_item
     * @param  array<int|string, mixed>  $alasanPerBaris  kunci id_trf_item
     */
    public function konfirmasi(Transfer $transfer, array $qtyTerimaPerBaris, array $alasanPerBaris = []): Transfer
    {
        return DB::transaction(function () use ($transfer, $qtyTerimaPerBaris, $alasanPerBaris) {
            $data = Transfer::query()
                ->lockForUpdate()
                ->with(['items.batch'])
                ->findOrFail($transfer->id_transfer);

            if ($data->status !== StatusTransfer::DIKIRIM) {
                throw new DomainException('Hanya transfer berstatus DIKIRIM yang dapat dikonfirmasi.');
            }

            $tgl = CarbonImmutable::parse($data->tgl);
            $this->inventory->pastikanPeriodeBuka($tgl, 'Transfer stok');

            foreach ($data->items as $line) {
                $kunci = (int) $line->id_trf_item;

                if (! array_key_exists($kunci, $qtyTerimaPerBaris)) {
                    throw new InvalidArgumentException('Qty terima semua baris transfer wajib diisi.');
                }

                $qtyKirim = (string) $line->qty_kirim;
                $qtyTerima = Desimal::normalisasi($qtyTerimaPerBaris[$kunci], 'Qty terima', 3);

                if (bccomp($qtyTerima, '0', 3) === -1) {
                    throw new InvalidArgumentException('Qty terima tidak boleh negatif.');
                }

                if (bccomp($qtyTerima, $qtyKirim, 3) === 1) {
                    throw new DomainException('Qty terima tidak boleh melebihi qty kirim.');
                }

                $selisih = bccomp($qtyTerima, $qtyKirim, 3) === -1;
                $alasan = trim((string) ($alasanPerBaris[$kunci] ?? ''));

                if ($selisih && $alasan === '') {
                    throw new InvalidArgumentException('Alasan selisih wajib diisi bila qty terima lebih kecil dari qty kirim.');
                }

                if (mb_strlen($alasan) > 255) {
                    throw new InvalidArgumentException('Alasan selisih maksimal 255 karakter.');
                }

                $line->update([
                    'qty_terima' => $qtyTerima,
                    'alasan_selisih' => $selisih ? $alasan : null,
                ]);

                if (bccomp($qtyTerima, '0', 3) !== 1) {
                    continue;
                }

                $batch = Batch::query()->lockForUpdate()->find($line->id_batch);

                if (! $batch) {
                    throw new DomainException('Batch pada transfer tidak ditemukan.');
                }

                $this->inventory->tambahStok($data->wh_tujuan, $batch->id_batch, $qtyTerima);
                $this->inventory->catatMutasi(
                    $tgl->toDateString(),
                    $batch->id_item,
                    $batch->id_batch,
                    $data->wh_tujuan,
                    TipeMutasi::TRF_IN,
                    $qtyTerima,
                    $this->inventory->nilaiMutasi($qtyTerima, (string) $batch->harga_satuan),
                    'TRF',
                    $data->id_transfer,
                );
            }

            $data->update(['status' => StatusTransfer::SELESAI->value]);

            return $data->fresh(['items.batch.item', 'warehouseAsal', 'warehouseTujuan', 'user']);
        });
    }

    public function batalkan(Transfer $transfer): Transfer
    {
        return DB::transaction(function () use ($transfer) {
            $data = Transfer::query()->lockForUpdate()->findOrFail($transfer->id_transfer);

            if ($data->status !== StatusTransfer::DRAFT) {
                throw new DomainException('Hanya transfer berstatus DRAFT yang dapat dibatalkan.');
            }

            $data->update(['status' => StatusTransfer::BATAL->value]);

            return $data->fresh(['items.batch.item', 'warehouseAsal', 'warehouseTujuan', 'user']);
        });
    }
}
