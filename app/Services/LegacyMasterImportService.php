<?php

namespace App\Services;

use App\Enums\AkunTipe;
use App\Enums\ItemKategori;
use App\Enums\SaldoNormal;
use App\Enums\TipeKasBank;
use App\Enums\WarehouseTipe;
use App\Models\Account;
use App\Models\CashbankAccount;
use App\Models\Item;
use App\Models\LegacyIdMap;
use App\Models\Measurement;
use App\Models\Supplier;
use App\Models\Warehouse;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class LegacyMasterImportService
{
    /**
     * Impor semua master data legacy ke tabel baru dalam satu transaksi.
     *
     * @return array<string, array{baru: int, diperbarui: int, sudah_ada: int, dilewati: int}>
     */
    public function imporSemua(): array
    {
        return DB::transaction(fn () => [
            'measurements' => $this->prosesMeasurements(),
            'warehouses' => $this->prosesWarehouses(),
            'suppliers' => $this->prosesSuppliers(),
            'accounts' => $this->prosesAccounts(),
            'cashbank_accounts' => $this->prosesCashbankAccounts(),
            'items' => $this->prosesItems(),
        ]);
    }

    /**
     * @return array{baru: int, diperbarui: int, sudah_ada: int, dilewati: int}
     */
    public function imporMeasurements(): array
    {
        return DB::transaction(fn () => $this->prosesMeasurements());
    }

    /**
     * @return array{baru: int, diperbarui: int, sudah_ada: int, dilewati: int}
     */
    public function imporWarehouses(): array
    {
        return DB::transaction(fn () => $this->prosesWarehouses());
    }

    /**
     * @return array{baru: int, diperbarui: int, sudah_ada: int, dilewati: int}
     */
    public function imporSuppliers(): array
    {
        return DB::transaction(fn () => $this->prosesSuppliers());
    }

    /**
     * @return array{baru: int, diperbarui: int, sudah_ada: int, dilewati: int}
     */
    public function imporAccounts(): array
    {
        return DB::transaction(fn () => $this->prosesAccounts());
    }

    /**
     * @return array{baru: int, diperbarui: int, sudah_ada: int, dilewati: int}
     */
    public function imporCashbankAccounts(): array
    {
        return DB::transaction(fn () => $this->prosesCashbankAccounts());
    }

    /**
     * @return array{baru: int, diperbarui: int, sudah_ada: int, dilewati: int}
     */
    public function imporItems(): array
    {
        return DB::transaction(fn () => $this->prosesItems());
    }

    /**
     * @return array{baru: int, diperbarui: int, sudah_ada: int, dilewati: int}
     */
    private function prosesMeasurements(): array
    {
        $hitung = $this->hitung();

        foreach (DB::table('ms_satuan')->orderBy('kd_satuan')->get() as $baris) {
            $kode = $this->teks($baris->kd_satuan);

            if ($kode === null) {
                $hitung['dilewati']++;

                continue;
            }

            $nama = mb_substr($this->teks($baris->nm_satuan) ?? $kode, 0, 80);
            $simbol = mb_strtolower(mb_substr($kode, 0, 20));
            $aktif = ! $this->benar($baris->stat);
            $peta = $this->peta('ms_satuan', $kode);
            $measurement = $peta ? Measurement::withTrashed()->find($peta->new_id) : null;

            if ($measurement !== null) {
                if ($measurement->trashed()) {
                    $measurement->restore();
                }

                $measurement->update(['nama' => $nama, 'simbol' => $simbol, 'aktif' => $aktif]);
                $hitung['diperbarui']++;
            } else {
                $existing = Measurement::withTrashed()
                    ->whereRaw('LOWER(kode) = ?', [mb_strtolower($kode)])
                    ->first();

                if ($existing !== null) {
                    if ($existing->trashed()) {
                        $existing->restore();
                    }

                    $measurement = $existing;
                    $hitung['sudah_ada']++;
                } else {
                    $measurement = Measurement::query()->create([
                        'kode' => $kode,
                        'nama' => $nama,
                        'simbol' => $simbol,
                        'deskripsi' => null,
                        'aktif' => $aktif,
                    ]);
                    $hitung['baru']++;
                }
            }

            $this->catatPeta('ms_satuan', $kode, 'measurements', $measurement->id_measurement);
        }

        return $hitung;
    }

    /**
     * @return array{baru: int, diperbarui: int, sudah_ada: int, dilewati: int}
     */
    private function prosesWarehouses(): array
    {
        $hitung = $this->hitung();
        $pemetaanTipe = config('legacy.warehouse_tipe', []);
        $tipeDefault = (string) config('legacy.warehouse_tipe_default', 'CHILLER');

        foreach (DB::table('ms_gudang')->orderBy('kd_gudang')->get() as $baris) {
            $kunci = $this->teks($baris->kd_gudang);

            if ($kunci === null) {
                $hitung['dilewati']++;

                continue;
            }

            $nama = mb_substr($this->teks($baris->nm_gudang) ?? $kunci, 0, 100);
            $tipeMentah = (string) ($pemetaanTipe[$kunci] ?? $tipeDefault);
            $tipe = WarehouseTipe::tryFrom($tipeMentah);

            if ($tipe === null) {
                throw new RuntimeException("Tipe gudang legacy tidak dikenal: {$tipeMentah}");
            }

            $peta = $this->peta('ms_gudang', $kunci);
            $warehouse = $peta ? Warehouse::withTrashed()->find($peta->new_id) : null;

            if ($warehouse !== null) {
                if ($warehouse->trashed()) {
                    $warehouse->restore();
                }

                $warehouse->update(['nama' => $nama, 'tipe' => $tipe->value]);
                $hitung['diperbarui']++;
            } else {
                $existing = Warehouse::withTrashed()
                    ->whereRaw('LOWER(nama) = ?', [mb_strtolower($nama)])
                    ->first();

                if ($existing !== null) {
                    if ($existing->trashed()) {
                        $existing->restore();
                    }

                    $warehouse = $existing;
                    $hitung['sudah_ada']++;
                } else {
                    $warehouse = Warehouse::query()->create(['nama' => $nama, 'tipe' => $tipe->value]);
                    $hitung['baru']++;
                }
            }

            $this->catatPeta('ms_gudang', $kunci, 'warehouses', $warehouse->id_warehouse);
        }

        return $hitung;
    }

    /**
     * @return array{baru: int, diperbarui: int, sudah_ada: int, dilewati: int}
     */
    private function prosesSuppliers(): array
    {
        $hitung = $this->hitung();

        foreach (DB::table('ms_supplier')->orderBy('kd_sup')->get() as $baris) {
            $kunci = $this->teks($baris->kd_sup);
            $namaMentah = $this->teks($baris->nm_sup);

            if ($kunci === null || $namaMentah === null) {
                $hitung['dilewati']++;

                continue;
            }

            $nama = mb_substr($namaMentah, 0, 120);
            $kontakBagian = array_values(array_filter([
                $this->teks($baris->contact_person),
                $this->teks($baris->telp_sup),
                $this->teks($baris->email_sup),
            ], fn (?string $nilai) => $nilai !== null));
            $kontak = $kontakBagian === [] ? null : mb_substr(implode(' / ', $kontakBagian), 0, 120);
            $atribut = [
                'nama' => $nama,
                'kontak' => $kontak,
                'alamat' => $this->teks($baris->add_sup),
                'termin_hari' => 0,
            ];

            $peta = $this->peta('ms_supplier', $kunci);
            $supplier = $peta ? Supplier::withTrashed()->find($peta->new_id) : null;

            if ($supplier !== null) {
                if ($supplier->trashed()) {
                    $supplier->restore();
                }

                $supplier->update($atribut);
                $hitung['diperbarui']++;
            } else {
                $existing = Supplier::withTrashed()
                    ->whereRaw('LOWER(nama) = ?', [mb_strtolower($nama)])
                    ->first();

                if ($existing !== null) {
                    if ($existing->trashed()) {
                        $existing->restore();
                    }

                    $supplier = $existing;
                    $hitung['sudah_ada']++;
                } else {
                    $supplier = Supplier::query()->create($atribut);
                    $hitung['baru']++;
                }
            }

            $this->catatPeta('ms_supplier', $kunci, 'suppliers', $supplier->id_supplier);
        }

        return $hitung;
    }

    /**
     * @return array{baru: int, diperbarui: int, sudah_ada: int, dilewati: int}
     */
    private function prosesAccounts(): array
    {
        $hitung = $this->hitung();
        $pemetaanTipe = config('legacy.account_tipe_golongan', []);
        $tipeDefault = (string) config('legacy.account_tipe_default', 'BEBAN');
        $otherPendapatan = config('legacy.account_pendapatan_other', []);

        foreach (DB::table('ms_coa')->orderBy('kd_coa')->get() as $baris) {
            $kode = $this->teks($baris->kd_coa);

            if ($kode === null) {
                $hitung['dilewati']++;

                continue;
            }

            $nama = mb_substr($this->teks($baris->nm_coa) ?? $kode, 0, 120);
            $golongan = strtoupper($this->teks($baris->golongan) ?? '');
            $tipeMentah = (string) ($pemetaanTipe[$golongan] ?? $tipeDefault);

            if ($golongan === 'OTHER' && in_array($kode, $otherPendapatan, true)) {
                $tipeMentah = AkunTipe::PENDAPATAN->value;
            }

            $tipe = AkunTipe::tryFrom($tipeMentah);

            if ($tipe === null) {
                throw new RuntimeException("Tipe akun legacy tidak dikenal: {$tipeMentah}");
            }

            $saldoNormal = in_array($tipe, [AkunTipe::ASET, AkunTipe::BEBAN], true)
                ? SaldoNormal::DEBIT
                : SaldoNormal::KREDIT;
            $atribut = [
                'nama' => $nama,
                'tipe' => $tipe->value,
                'saldo_normal' => $saldoNormal->value,
            ];

            $peta = $this->peta('ms_coa', $kode);
            $akun = $peta ? Account::withTrashed()->find($peta->new_id) : null;

            if ($akun !== null) {
                if ($akun->trashed()) {
                    $akun->restore();
                }

                $akun->update($atribut);
                $hitung['diperbarui']++;
            } else {
                $existing = Account::withTrashed()->where('kode', $kode)->first();

                if ($existing !== null) {
                    if ($existing->trashed()) {
                        $existing->restore();
                    }

                    $akun = $existing;
                    $hitung['sudah_ada']++;
                } else {
                    $akun = Account::query()->create(array_merge(['kode' => $kode], $atribut));
                    $hitung['baru']++;
                }
            }

            $this->catatPeta('ms_coa', $kode, 'accounts', $akun->id_akun);
        }

        return $hitung;
    }

    /**
     * @return array{baru: int, diperbarui: int, sudah_ada: int, dilewati: int}
     */
    private function prosesCashbankAccounts(): array
    {
        $hitung = $this->hitung();
        $pemetaanTipe = config('legacy.cashbank_tipe', []);
        $tipeDefault = (string) config('legacy.cashbank_tipe_default', 'KAS');

        foreach (DB::table('ms_kas_bank')->orderBy('kd_kas_bank')->get() as $baris) {
            $kunci = $this->teks($baris->kd_kas_bank);

            if ($kunci === null) {
                $hitung['dilewati']++;

                continue;
            }

            $akunId = null;
            $kodeCoa = $this->teks($baris->kd_coa);

            if ($kodeCoa !== null) {
                $petaAkun = $this->peta('ms_coa', $kodeCoa);
                $akunId = $petaAkun?->new_id ?? Account::withTrashed()->where('kode', $kodeCoa)->value('id_akun');
            }

            if (! $akunId) {
                $hitung['dilewati']++;

                continue;
            }

            $nama = mb_substr($this->teks($baris->nm_kas_bank) ?? $kunci, 0, 100);
            $tipeMentah = (string) ($pemetaanTipe[(int) $baris->tipe_kas_bank] ?? $tipeDefault);
            $tipe = TipeKasBank::tryFrom($tipeMentah);

            if ($tipe === null) {
                throw new RuntimeException("Tipe kas/bank legacy tidak dikenal: {$tipeMentah}");
            }

            $peta = $this->peta('ms_kas_bank', $kunci);
            $kasbank = $peta ? CashbankAccount::find($peta->new_id) : null;

            if ($kasbank !== null) {
                $kasbank->update(['id_akun' => $akunId, 'nama' => $nama, 'tipe' => $tipe->value]);
                $hitung['diperbarui']++;
            } else {
                $existing = CashbankAccount::query()
                    ->whereRaw('LOWER(nama) = ?', [mb_strtolower($nama)])
                    ->first();

                if ($existing !== null) {
                    $kasbank = $existing;
                    $hitung['sudah_ada']++;
                } else {
                    $kasbank = CashbankAccount::query()->create([
                        'id_akun' => $akunId,
                        'nama' => $nama,
                        'tipe' => $tipe->value,
                    ]);
                    $hitung['baru']++;
                }
            }

            $this->catatPeta('ms_kas_bank', $kunci, 'cashbank_accounts', $kasbank->id_kasbank);
        }

        return $hitung;
    }

    /**
     * @return array{baru: int, diperbarui: int, sudah_ada: int, dilewati: int}
     */
    private function prosesItems(): array
    {
        $hitung = $this->hitung();
        $pembelianTerakhir = $this->pembelianTerakhir();
        $kategori = ItemKategori::tryFrom(strtoupper((string) config('legacy.default_kategori', 'KERING')))
            ?? ItemKategori::KERING;
        $shelfLife = max(1, (int) config('legacy.default_shelf_life_hari', 7));
        $konversi = $this->desimal(config('legacy.default_konversi', '1.000'), 3);
        $satuan = [];

        foreach (Measurement::query()->get() as $measurement) {
            $satuan[mb_strtolower(trim((string) $measurement->kode))] = [
                'id' => $measurement->id_measurement,
                'simbol' => $measurement->simbol,
            ];
        }

        $terpakai = [];

        foreach (Item::withTrashed()->pluck('kode') as $kodeAda) {
            $terpakai[mb_strtolower(trim((string) $kodeAda))] = true;
        }

        $satuanDefault = function () use (&$satuan): array {
            $kode = trim((string) config('legacy.default_satuan', 'PCS'));
            $kunci = mb_strtolower($kode);

            if (isset($satuan[$kunci])) {
                return $satuan[$kunci];
            }

            $measurement = Measurement::query()->create([
                'kode' => $kode,
                'nama' => $kode,
                'simbol' => mb_substr($kunci, 0, 20),
                'deskripsi' => null,
                'aktif' => true,
            ]);

            return $satuan[$kunci] = [
                'id' => $measurement->id_measurement,
                'simbol' => $measurement->simbol,
            ];
        };

        foreach (DB::table('ms_barang')->orderBy('kd_brg')->get() as $baris) {
            $kunci = $this->teks($baris->kd_brg);

            if ($kunci === null) {
                $hitung['dilewati']++;

                continue;
            }

            $nama = mb_substr(
                $this->teks($baris->nm_brg1) ?? $this->teks($baris->nm_brg2) ?? $kunci,
                0,
                120,
            );
            $pembelian = $pembelianTerakhir[$kunci] ?? null;
            $kodeSatuan = $pembelian['satuan'] ?? null;
            $unit = ($kodeSatuan !== null ? ($satuan[mb_strtolower($kodeSatuan)] ?? null) : null)
                ?? $satuanDefault();
            $simbol = mb_substr((string) ($unit['simbol'] ?: mb_strtolower((string) $kodeSatuan)), 0, 20);
            $atribut = [
                'nama' => $nama,
                'kategori' => $kategori->value,
                'id_satuan_beli' => $unit['id'],
                'id_satuan_pakai' => $unit['id'],
                'satuan_beli' => $simbol,
                'satuan_pakai' => $simbol,
                'konversi' => $konversi,
                'shelf_life_hari' => $shelfLife,
                'stok_min' => $this->desimal($baris->stock_min, 3),
                'harga_beli_terakhir' => $this->desimal($pembelian['harga'] ?? '0', 2),
                'aktif' => ! $this->benar($baris->stat),
            ];

            $peta = $this->peta('ms_barang', $kunci);
            $item = $peta ? Item::withTrashed()->find($peta->new_id) : null;

            if ($item !== null) {
                if ($item->trashed()) {
                    $item->restore();
                }

                $item->update($atribut);
                $hitung['diperbarui']++;
            } else {
                $kodeBaru = $this->kodeItem($kunci, $terpakai);
                $item = Item::query()->create(array_merge(['kode' => $kodeBaru], $atribut));
                $terpakai[mb_strtolower($kodeBaru)] = true;
                $hitung['baru']++;
            }

            $this->catatPeta('ms_barang', $kunci, 'items', $item->id_item);
        }

        return $hitung;
    }

    /**
     * Harga beli dan satuan dari transaksi pembelian terakhir tiap barang.
     *
     * @return array<string, array{harga: ?string, satuan: ?string}>
     */
    private function pembelianTerakhir(): array
    {
        $hasil = [];
        $baris = DB::table('trx_pembelian_det as d')
            ->join('trx_pembelian_h as h', 'h.kd_pembelian', '=', 'd.kd_pembelian')
            ->select(['d.kd_brg', 'd.kd_satuan', 'd.harga_beli', 'h.tgl_trx', 'h.kd_pembelian', 'd.no_urut'])
            ->orderBy('h.tgl_trx')
            ->orderBy('h.kd_pembelian')
            ->orderBy('d.no_urut');

        foreach ($baris->cursor() as $data) {
            $kunci = $this->teks($data->kd_brg);

            if ($kunci === null) {
                continue;
            }

            $hasil[$kunci] ??= ['harga' => null, 'satuan' => null];

            if ($data->harga_beli !== null && $this->teks($data->harga_beli) !== null) {
                $hasil[$kunci]['harga'] = (string) $data->harga_beli;
            }

            $satuan = $this->teks($data->kd_satuan);

            if ($satuan !== null) {
                $hasil[$kunci]['satuan'] = $satuan;
            }
        }

        return $hasil;
    }

    /**
     * @param  array<string, bool>  $terpakai
     */
    private function kodeItem(string $kunci, array $terpakai): string
    {
        $rapi = preg_replace('/\s+/u', ' ', trim($kunci)) ?? trim($kunci);
        $panjangMaks = 30;

        if (mb_strlen($rapi) > $panjangMaks) {
            $kode = mb_substr($rapi, 0, $panjangMaks - 9).'-'.substr(sha1($kunci), 0, 8);
        } else {
            $kode = $rapi;
        }

        $percobaan = 0;

        while (isset($terpakai[mb_strtolower($kode)])
            || Item::withTrashed()->whereRaw('LOWER(kode) = ?', [mb_strtolower($kode)])->exists()) {
            $percobaan++;
            $suffix = '-'.substr(sha1($kunci.'#'.$percobaan), 0, 6);
            $kode = mb_substr($rapi, 0, $panjangMaks - strlen($suffix)).$suffix;
        }

        return $kode;
    }

    private function peta(string $tabelLegacy, string $kunci): ?LegacyIdMap
    {
        return LegacyIdMap::query()
            ->where('legacy_table', $tabelLegacy)
            ->where('legacy_key', $kunci)
            ->first();
    }

    private function catatPeta(string $tabelLegacy, string $kunci, string $tabelBaru, int $idBaru): void
    {
        LegacyIdMap::query()->updateOrCreate(
            ['legacy_table' => $tabelLegacy, 'legacy_key' => $kunci],
            ['new_table' => $tabelBaru, 'new_id' => $idBaru],
        );
    }

    /**
     * @return array{baru: int, diperbarui: int, sudah_ada: int, dilewati: int}
     */
    private function hitung(): array
    {
        return ['baru' => 0, 'diperbarui' => 0, 'sudah_ada' => 0, 'dilewati' => 0];
    }

    private function teks(mixed $nilai): ?string
    {
        if ($nilai === null) {
            return null;
        }

        $hasil = trim((string) $nilai);

        return $hasil === '' ? null : $hasil;
    }

    private function benar(mixed $nilai): bool
    {
        if (is_bool($nilai)) {
            return $nilai;
        }

        return in_array(strtolower(trim((string) $nilai)), ['1', 'true', 't', 'y', 'yes'], true);
    }

    /**
     * Bulatkan angka legacy (float) menjadi string desimal dengan bcmath.
     */
    private function desimal(mixed $nilai, int $skala): string
    {
        if ($nilai === null || trim((string) $nilai) === '') {
            return bcadd('0', '0', $skala);
        }

        $angka = trim((string) $nilai);

        if (! is_numeric($angka)) {
            throw new RuntimeException("Nilai numerik legacy tidak valid: {$angka}");
        }

        $negatif = str_starts_with($angka, '-');

        if ($negatif) {
            $angka = substr($angka, 1);
        }

        $angka = ltrim($angka, '+');

        if (stripos($angka, 'e') !== false) {
            throw new RuntimeException("Notasi ilmiah legacy tidak didukung: {$angka}");
        }

        $pembulatan = '0.'.str_repeat('0', $skala).'5';
        $hasil = bcadd($angka, $pembulatan, $skala);

        if ($negatif && bccomp($hasil, '0', $skala) !== 0) {
            return '-'.$hasil;
        }

        return $hasil;
    }
}
