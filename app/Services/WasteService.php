<?php

namespace App\Services;

use App\Enums\JenisWaste;
use App\Enums\TipeMutasi;
use App\Events\TransaksiTerposting;
use App\Models\Batch;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\Waste;
use App\Support\Desimal;
use App\Support\Uang;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class WasteService
{
    public function __construct(private readonly InventoryService $inventory) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function catat(array $data): Waste
    {
        return DB::transaction(function () use ($data) {
            try {
                $tgl = CarbonImmutable::parse((string) ($data['tgl'] ?? ''));
            } catch (\Throwable) {
                throw new InvalidArgumentException('Tanggal waste tidak valid.');
            }

            $this->inventory->pastikanPeriodeBuka($tgl, 'Waste');

            $idWarehouse = (int) ($data['id_warehouse'] ?? 0);
            if (! Warehouse::query()->whereKey($idWarehouse)->exists()) {
                throw new InvalidArgumentException('Lokasi simpan tidak ditemukan.');
            }

            $idUser = (int) ($data['id_user'] ?? Auth::id());
            if ($idUser <= 0 || ! User::query()->whereKey($idUser)->exists()) {
                throw new InvalidArgumentException('Pengguna pencatat waste tidak ditemukan.');
            }

            $catatan = trim((string) ($data['catatan'] ?? ''));
            if ($catatan === '') {
                throw new InvalidArgumentException('Alasan waste wajib diisi.');
            }

            if (mb_strlen($catatan) > 255) {
                throw new InvalidArgumentException('Alasan waste maksimal 255 karakter.');
            }

            $inputItems = $data['items'] ?? [];
            if (! is_array($inputItems) || $inputItems === []) {
                throw new InvalidArgumentException('Pilih minimal satu batch untuk dicatat sebagai waste.');
            }

            $baris = [];
            $batchTerpakai = [];

            foreach ($inputItems as $line) {
                $idBatch = (int) ($line['id_batch'] ?? 0);
                $batch = Batch::query()->with('item')->find($idBatch);

                if (! $batch) {
                    throw new InvalidArgumentException('Batch waste tidak ditemukan.');
                }

                if (isset($batchTerpakai[$idBatch])) {
                    throw new InvalidArgumentException('Batch yang sama tidak boleh muncul lebih dari sekali dalam satu waste.');
                }
                $batchTerpakai[$idBatch] = true;

                $jenis = $line['jenis'] ?? null;
                if (! $jenis instanceof JenisWaste) {
                    $jenis = JenisWaste::tryFrom((string) $jenis);
                }

                if (! $jenis) {
                    throw new InvalidArgumentException('Jenis waste tidak valid.');
                }

                $qty = Desimal::normalisasi($line['qty'] ?? '0', 'Qty waste', 3);
                if (bccomp($qty, '0', 3) !== 1) {
                    throw new InvalidArgumentException('Qty waste harus lebih dari 0.');
                }

                $baris[] = [
                    'batch' => $batch,
                    'jenis' => $jenis,
                    'qty' => $qty,
                ];
            }

            $waste = Waste::create([
                'tgl' => $tgl->toDateString(),
                'id_warehouse' => $idWarehouse,
                'id_user' => $idUser,
                'catatan' => $catatan,
            ]);

            $nominalKategori = [];

            foreach ($baris as $line) {
                $batch = Batch::query()->lockForUpdate()->with('item')->findOrFail($line['batch']->id_batch);

                $this->inventory->kurangiStok($idWarehouse, $batch->id_batch, $line['qty']);

                $nilai = Uang::kali($line['qty'], (string) $batch->harga_satuan);

                $waste->items()->create([
                    'id_batch' => $batch->id_batch,
                    'jenis' => $line['jenis']->value,
                    'qty' => $line['qty'],
                    'nilai' => $nilai,
                ]);

                $this->inventory->catatMutasi(
                    $tgl->toDateString(),
                    $batch->id_item,
                    $batch->id_batch,
                    $idWarehouse,
                    TipeMutasi::WASTE,
                    '-'.$line['qty'],
                    $this->inventory->nilaiMutasi('-'.$line['qty'], (string) $batch->harga_satuan),
                    'WASTE',
                    $waste->id_waste,
                );

                $kategori = $batch->item?->kategori?->value;
                if ($kategori !== null && bccomp($nilai, '0', 2) === 1) {
                    $nominalKategori[$kategori] = bcadd($nominalKategori[$kategori] ?? '0.00', $nilai, 2);
                }
            }

            $barisJurnal = [];
            foreach ($nominalKategori as $kategori => $nominal) {
                $barisJurnal[] = [
                    'event' => 'waste_trimming',
                    'konteks' => $kategori,
                    'nominal' => $nominal,
                ];
            }

            if ($barisJurnal !== []) {
                TransaksiTerposting::dispatch(
                    'WASTE',
                    (int) $waste->id_waste,
                    $tgl->toDateString(),
                    $idUser,
                    'Waste dan trimming',
                    $barisJurnal,
                );
            }

            return $waste->fresh(['warehouse', 'user', 'items.batch.item']);
        });
    }
}
