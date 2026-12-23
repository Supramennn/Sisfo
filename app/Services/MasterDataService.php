<?php

namespace App\Services;

use App\Models\Account;
use App\Models\Item;
use App\Models\JournalMapping;
use App\Models\Measurement;
use App\Models\Supplier;
use App\Models\Warehouse;
use DomainException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class MasterDataService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function simpanItem(array $data, ?Item $item = null): Item
    {
        if (bccomp((string) ($data['konversi'] ?? '0'), '0', 3) !== 1) {
            throw new InvalidArgumentException('Konversi harus lebih dari 0.');
        }

        $attributes = [
            'kode' => $data['kode'],
            'nama' => $data['nama'],
            'kategori' => $data['kategori'],
            'satuan_beli' => $data['satuan_beli'],
            'satuan_pakai' => $data['satuan_pakai'],
            'konversi' => $data['konversi'],
            'shelf_life_hari' => $data['shelf_life_hari'],
            'stok_min' => $data['stok_min'],
            'harga_beli_terakhir' => $data['harga_beli_terakhir'],
            'aktif' => (bool) ($data['aktif'] ?? true),
            'id_satuan_beli' => Measurement::query()->where('simbol', $data['satuan_beli'])->value('id_measurement'),
            'id_satuan_pakai' => Measurement::query()->where('simbol', $data['satuan_pakai'])->value('id_measurement'),
        ];

        return DB::transaction(fn () => $item ? tap($item)->update($attributes) : Item::create($attributes));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function simpanMeasurement(array $data, ?Measurement $measurement = null): Measurement
    {
        $attributes = [
            'kode' => strtoupper(trim((string) $data['kode'])),
            'nama' => trim((string) $data['nama']),
            'simbol' => trim((string) $data['simbol']),
            'deskripsi' => isset($data['deskripsi']) && trim((string) $data['deskripsi']) !== ''
                ? trim((string) $data['deskripsi'])
                : null,
            'aktif' => (bool) ($data['aktif'] ?? true),
        ];

        return DB::transaction(fn () => $measurement ? tap($measurement)->update($attributes) : Measurement::create($attributes));
    }

    public function hapusMeasurement(Measurement $measurement): void
    {
        $dipakai = Item::withTrashed()
            ->where('id_satuan_beli', $measurement->id_measurement)
            ->orWhere('id_satuan_pakai', $measurement->id_measurement)
            ->exists();

        if ($dipakai) {
            throw new DomainException('Measurement masih dipakai oleh item dan tidak dapat dihapus.');
        }

        DB::transaction(fn () => $measurement->delete());
    }

    public function hapusItem(Item $item): void
    {
        DB::transaction(fn () => $item->delete());
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function simpanSupplier(array $data, ?Supplier $supplier = null): Supplier
    {
        $attributes = [
            'nama' => $data['nama'],
            'kontak' => $data['kontak'] ?? null,
            'alamat' => $data['alamat'] ?? null,
            'termin_hari' => $data['termin_hari'],
        ];

        return DB::transaction(fn () => $supplier ? tap($supplier)->update($attributes) : Supplier::create($attributes));
    }

    public function hapusSupplier(Supplier $supplier): void
    {
        DB::transaction(fn () => $supplier->delete());
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function simpanWarehouse(array $data, ?Warehouse $warehouse = null): Warehouse
    {
        $attributes = ['nama' => $data['nama'], 'tipe' => $data['tipe']];

        return DB::transaction(fn () => $warehouse ? tap($warehouse)->update($attributes) : Warehouse::create($attributes));
    }

    public function hapusWarehouse(Warehouse $warehouse): void
    {
        DB::transaction(fn () => $warehouse->delete());
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function simpanAkun(array $data, ?Account $account = null): Account
    {
        $attributes = [
            'kode' => $data['kode'],
            'nama' => $data['nama'],
            'tipe' => $data['tipe'],
            'saldo_normal' => $data['saldo_normal'],
        ];

        return DB::transaction(fn () => $account ? tap($account)->update($attributes) : Account::create($attributes));
    }

    public function hapusAkun(Account $account): void
    {
        $dipakai = JournalMapping::query()
            ->where('id_akun_debit', $account->id_akun)
            ->orWhere('id_akun_kredit', $account->id_akun)
            ->exists();

        if ($dipakai) {
            throw new DomainException('Akun masih dipakai di aturan jurnal dan tidak dapat dihapus.');
        }

        DB::transaction(fn () => $account->delete());
    }
}
