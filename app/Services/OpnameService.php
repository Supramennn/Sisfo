<?php

namespace App\Services;

use App\Enums\Peran;
use App\Enums\StatusOpname;
use App\Enums\TipeMutasi;
use App\Events\TransaksiTerposting;
use App\Models\Item;
use App\Models\Opname;
use App\Models\User;
use App\Models\Warehouse;
use App\Notifications\NotifikasiSistem;
use App\Support\Desimal;
use App\Support\NomorDokumen;
use App\Support\Uang;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class OpnameService
{
    public function __construct(
        private readonly InventoryService $inventory,
        private readonly NotifikasiService $notifikasi,
    ) {}

    /**
     * Snapshot qty sistem diambil saat sesi dibuat agar angka pembanding tidak bergeser selama hitung fisik.
     *
     * @param  array<string, mixed>  $data
     */
    public function mulai(array $data): Opname
    {
        return DB::transaction(function () use ($data) {
            try {
                $tgl = CarbonImmutable::parse((string) ($data['tgl'] ?? ''));
            } catch (\Throwable) {
                throw new InvalidArgumentException('Tanggal opname tidak valid.');
            }

            $this->inventory->pastikanPeriodeBuka($tgl, 'Opname');

            $idWarehouse = (int) ($data['id_warehouse'] ?? 0);
            if (! Warehouse::query()->whereKey($idWarehouse)->exists()) {
                throw new InvalidArgumentException('Lokasi simpan tidak ditemukan.');
            }

            $idUser = (int) ($data['id_user'] ?? Auth::id());
            if ($idUser <= 0 || ! User::query()->whereKey($idUser)->exists()) {
                throw new InvalidArgumentException('Pengguna pembuat opname tidak ditemukan.');
            }

            $items = Item::query()->where('aktif', true)->orderBy('nama')->get();
            if ($items->isEmpty()) {
                throw new DomainException('Belum ada item aktif yang dapat dihitung.');
            }

            $opname = Opname::create([
                'no_opname' => NomorDokumen::berikutnya('OPN', 'opnames', 'no_opname', 'tgl', $tgl->toDateString()),
                'tgl' => $tgl->toDateString(),
                'id_warehouse' => $idWarehouse,
                'status' => StatusOpname::DRAFT->value,
                'id_user' => $idUser,
                'id_approver' => null,
            ]);

            foreach ($items as $item) {
                $sistem = $this->inventory->totalStokItemDiWarehouse((int) $item->id_item, $idWarehouse);

                $opname->items()->create([
                    'id_item' => $item->id_item,
                    'qty_sistem' => $sistem,
                    'qty_fisik' => $sistem,
                    'selisih' => '0.000',
                    'nilai_selisih' => '0.00',
                ]);
            }

            return $opname->fresh(['warehouse', 'user', 'items.item']);
        });
    }

    /**
     * @param  array<int|string, mixed>  $qtyFisikPerBaris  kunci id_opname_item
     */
    public function simpanDraft(Opname $opname, array $qtyFisikPerBaris): Opname
    {
        return DB::transaction(function () use ($opname, $qtyFisikPerBaris) {
            $data = Opname::query()->lockForUpdate()->with('items.item')->findOrFail($opname->id_opname);

            if ($data->status !== StatusOpname::DRAFT) {
                throw new DomainException('Opname yang sudah diajukan tidak dapat diubah.');
            }

            $idsValid = $data->items->pluck('id_opname_item')->map(fn ($id) => (int) $id)->all();

            foreach (array_keys($qtyFisikPerBaris) as $kunci) {
                if (! in_array((int) $kunci, $idsValid, true)) {
                    throw new InvalidArgumentException('Baris opname tidak ditemukan pada sesi ini.');
                }
            }

            foreach ($data->items as $line) {
                $kunci = (int) $line->id_opname_item;
                $qtyFisik = array_key_exists($kunci, $qtyFisikPerBaris)
                    ? Desimal::normalisasi($qtyFisikPerBaris[$kunci], 'Qty fisik', 3)
                    : (string) $line->qty_fisik;

                if (bccomp($qtyFisik, '0', 3) === -1) {
                    throw new InvalidArgumentException('Qty fisik tidak boleh negatif.');
                }

                $selisih = bcsub($qtyFisik, (string) $line->qty_sistem, 3);

                $line->update([
                    'qty_fisik' => $qtyFisik,
                    'selisih' => $selisih,
                    'nilai_selisih' => $this->nilaiSelisih($data->id_warehouse, $line->item, $selisih),
                ]);
            }

            return $data->fresh(['warehouse', 'user', 'items.item']);
        });
    }

    public function ajukan(Opname $opname): Opname
    {
        return DB::transaction(function () use ($opname) {
            $data = Opname::query()->lockForUpdate()->with('items.item')->findOrFail($opname->id_opname);

            if ($data->status !== StatusOpname::DRAFT) {
                throw new DomainException('Hanya opname berstatus DRAFT yang dapat diajukan.');
            }

            $tgl = CarbonImmutable::parse($data->tgl);
            $this->inventory->pastikanPeriodeBuka($tgl, 'Opname');

            $melebihi = false;
            $adaSelisih = false;

            foreach ($data->items as $line) {
                $selisih = bcsub((string) $line->qty_fisik, (string) $line->qty_sistem, 3);

                $line->update([
                    'selisih' => $selisih,
                    'nilai_selisih' => $this->nilaiSelisih($data->id_warehouse, $line->item, $selisih),
                ]);

                if (bccomp($selisih, '0', 3) !== 0) {
                    $adaSelisih = true;
                }

                if ($this->melebihiToleransi((string) $line->qty_sistem, $selisih)) {
                    $melebihi = true;
                }
            }

            if ($melebihi) {
                $data->update([
                    'status' => StatusOpname::MENUNGGU_APPROVAL->value,
                    'id_approver' => null,
                    'tgl_posting' => null,
                ]);

                $this->notifikasi->kirimKePeran(
                    Peran::MANAJER_AKUNTANSI,
                    new NotifikasiSistem(
                        'persetujuan-opname:'.$data->id_opname,
                        'persetujuan_opname',
                        'Opname menunggu persetujuan',
                        "Opname {$data->no_opname} memiliki selisih di atas toleransi dan menunggu persetujuan Manajer Accounting.",
                        route('stok.opname-posting', absolute: false),
                    ),
                );

                return $data->fresh(['warehouse', 'user', 'items.item']);
            }

            if ($adaSelisih) {
                $this->postingPenyesuaian($data, $tgl->toDateString(), (int) $data->id_user);
            }

            $data->update([
                'status' => StatusOpname::SELESAI->value,
                'id_approver' => null,
                'tgl_posting' => CarbonImmutable::now()->toDateString(),
            ]);

            return $data->fresh(['warehouse', 'user', 'items.item', 'approver']);
        });
    }

    public function setujui(Opname $opname, ?User $approver = null): Opname
    {
        $approver = $this->pastikanManajer($approver);

        return DB::transaction(function () use ($opname, $approver) {
            $data = Opname::query()->lockForUpdate()->with('items.item')->findOrFail($opname->id_opname);

            if ($data->status !== StatusOpname::MENUNGGU_APPROVAL) {
                throw new DomainException('Hanya opname berstatus MENUNGGU_APPROVAL yang dapat disetujui.');
            }

            $tgl = CarbonImmutable::parse($data->tgl);
            $this->inventory->pastikanPeriodeBuka($tgl, 'Opname');

            $this->postingPenyesuaian($data, $tgl->toDateString(), (int) $approver->id_user);

            $data->update([
                'status' => StatusOpname::SELESAI->value,
                'id_approver' => $approver->id_user,
                'tgl_posting' => CarbonImmutable::now()->toDateString(),
            ]);

            return $data->fresh(['warehouse', 'user', 'items.item', 'approver']);
        });
    }

    public function tolak(Opname $opname, ?User $approver = null): Opname
    {
        $approver = $this->pastikanManajer($approver);

        return DB::transaction(function () use ($opname) {
            $data = Opname::query()->lockForUpdate()->findOrFail($opname->id_opname);

            if ($data->status !== StatusOpname::MENUNGGU_APPROVAL) {
                throw new DomainException('Hanya opname berstatus MENUNGGU_APPROVAL yang dapat ditolak.');
            }

            $data->update([
                'status' => StatusOpname::DRAFT->value,
                'id_approver' => null,
                'tgl_posting' => null,
            ]);

            return $data->fresh(['warehouse', 'user', 'items.item', 'approver']);
        });
    }

    public function melebihiToleransi(string $qtySistem, string $selisih): bool
    {
        if (bccomp($selisih, '0', 3) === 0) {
            return false;
        }

        if (bccomp($qtySistem, '0', 3) === 0) {
            return true;
        }

        $toleransi = $this->toleransiPersen();
        $mutlak = ltrim($selisih, '-');

        return bccomp(bcmul($mutlak, '100', 6), bcmul($toleransi, $qtySistem, 6), 6) === 1;
    }

    public function estimasiNilai(int $idWarehouse, int $idItem, string $selisih): string
    {
        $item = Item::query()->findOrFail($idItem);

        return $this->nilaiSelisih($idWarehouse, $item, $selisih);
    }

    private function postingPenyesuaian(Opname $opname, string $tgl, ?int $idUser = null): void
    {
        $opname->loadMissing('items.item');
        $kurangKategori = [];
        $lebihKategori = [];

        foreach ($opname->items as $line) {
            $selisih = bcsub((string) $line->qty_fisik, (string) $line->qty_sistem, 3);

            if (bccomp($selisih, '0', 3) === 0) {
                if (bccomp((string) $line->nilai_selisih, '0', 2) !== 0) {
                    $line->update(['nilai_selisih' => '0.00']);
                }

                continue;
            }

            $kategori = $this->kategoriItem((int) $line->id_item, $line->item);

            if (bccomp($selisih, '0', 3) === -1) {
                $qtyKurang = bcsub('0', $selisih, 3);
                $alokasi = $this->inventory->alokasiFefo(
                    $opname->id_warehouse,
                    (int) $line->id_item,
                    $qtyKurang,
                    null,
                    true,
                    true,
                    true,
                );

                $nilaiTotal = '0.00';

                foreach ($alokasi as $bagian) {
                    $qty = $bagian['qty'];
                    $nilai = Uang::kali($qty, (string) $bagian['harga_satuan']);

                    $this->inventory->kurangiStok($opname->id_warehouse, $bagian['id_batch'], $qty);
                    $this->inventory->catatMutasi(
                        $tgl,
                        (int) $line->id_item,
                        (int) $bagian['id_batch'],
                        $opname->id_warehouse,
                        TipeMutasi::OPNAME_ADJ,
                        '-'.$qty,
                        $this->inventory->nilaiMutasi('-'.$qty, (string) $bagian['harga_satuan']),
                        'OPNAME',
                        $opname->id_opname,
                    );

                    $nilaiTotal = bcadd($nilaiTotal, $nilai, 2);
                }

                $nilaiSigned = bccomp($nilaiTotal, '0', 2) === 0 ? '0.00' : '-'.$nilaiTotal;
                $line->update(['nilai_selisih' => $nilaiSigned]);

                if (bccomp($nilaiTotal, '0', 2) === 1) {
                    $kurangKategori[$kategori] = bcadd($kurangKategori[$kategori] ?? '0.00', $nilaiTotal, 2);
                }

                continue;
            }

            $batch = $this->batchPenambahan($opname->id_warehouse, (int) $line->id_item, true);

            if (! $batch) {
                $nama = $line->item?->nama ?? 'item';
                throw new DomainException("Stok fisik {$nama} bertambah, tetapi belum ada batch untuk item ini. Catat penerimaan terlebih dahulu.");
            }

            $qtyTambah = $selisih;
            $nilai = Uang::kali($qtyTambah, (string) $batch->harga_satuan);

            $this->inventory->tambahStok($opname->id_warehouse, (int) $batch->id_batch, $qtyTambah);
            $this->inventory->catatMutasi(
                $tgl,
                (int) $line->id_item,
                (int) $batch->id_batch,
                $opname->id_warehouse,
                TipeMutasi::OPNAME_ADJ,
                $qtyTambah,
                $nilai,
                'OPNAME',
                $opname->id_opname,
            );

            $line->update(['nilai_selisih' => $nilai]);

            if (bccomp($nilai, '0', 2) === 1) {
                $lebihKategori[$kategori] = bcadd($lebihKategori[$kategori] ?? '0.00', $nilai, 2);
            }
        }

        $barisJurnal = [];
        foreach ($kurangKategori as $kategori => $nominal) {
            $barisJurnal[] = [
                'event' => 'opname_kurang',
                'konteks' => $kategori,
                'nominal' => $nominal,
            ];
        }
        foreach ($lebihKategori as $kategori => $nominal) {
            $barisJurnal[] = [
                'event' => 'opname_lebih',
                'konteks' => $kategori,
                'nominal' => $nominal,
            ];
        }

        if ($barisJurnal !== []) {
            TransaksiTerposting::dispatch(
                'OPNAME',
                (int) $opname->id_opname,
                $tgl,
                $idUser ?? (int) $opname->id_user,
                "Penyesuaian opname #{$opname->id_opname}",
                $barisJurnal,
            );
        }
    }

    private function kategoriItem(int $idItem, ?Item $item): string
    {
        $data = $item ?? Item::withTrashed()->find($idItem);

        if (! $data) {
            throw new DomainException('Item opname tidak ditemukan untuk jurnal.');
        }

        return $data->kategori->value;
    }

    private function nilaiSelisih(int $idWarehouse, Item $item, string $selisih): string
    {
        if (bccomp($selisih, '0', 3) === 0) {
            return '0.00';
        }

        if (bccomp($selisih, '0', 3) === 1) {
            $batch = $this->batchPenambahan($idWarehouse, (int) $item->id_item);
            $harga = $batch ? (string) $batch->harga_satuan : (string) $item->harga_beli_terakhir;

            return Uang::kali($selisih, $harga);
        }

        $qtyKurang = bcsub('0', $selisih, 3);
        $alokasi = $this->inventory->alokasiFefo(
            $idWarehouse,
            (int) $item->id_item,
            $qtyKurang,
            null,
            false,
            true,
            false,
        );

        $nilaiTotal = '0.00';
        $sisa = $qtyKurang;

        foreach ($alokasi as $bagian) {
            $qty = $bagian['qty'];
            $nilaiTotal = bcadd($nilaiTotal, Uang::kali($qty, (string) $bagian['harga_satuan']), 2);
            $sisa = bcsub($sisa, $qty, 3);
        }

        if (bccomp($sisa, '0', 3) === 1) {
            $nilaiTotal = bcadd($nilaiTotal, Uang::kali($sisa, (string) $item->harga_beli_terakhir), 2);
        }

        return bccomp($nilaiTotal, '0', 2) === 0 ? '0.00' : '-'.$nilaiTotal;
    }

    private function batchPenambahan(int $idWarehouse, int $idItem, bool $kunci = false): ?object
    {
        $query = DB::table('batches as b')
            ->join('stock_balances as sb', function ($join) use ($idWarehouse) {
                $join->on('sb.id_batch', '=', 'b.id_batch')
                    ->where('sb.id_warehouse', '=', $idWarehouse);
            })
            ->where('b.id_item', $idItem)
            ->where('sb.qty', '>', 0)
            ->orderByDesc('b.tgl_terima')
            ->orderByDesc('b.id_batch')
            ->select(['b.id_batch', 'b.id_item', 'b.no_batch', 'b.harga_satuan']);

        if ($kunci) {
            $query->lockForUpdate();
        }

        $batch = $query->first();

        if ($batch) {
            return $batch;
        }

        $queryLain = DB::table('batches')
            ->where('id_item', $idItem)
            ->orderByDesc('tgl_terima')
            ->orderByDesc('id_batch')
            ->select(['id_batch', 'id_item', 'no_batch', 'harga_satuan']);

        if ($kunci) {
            $queryLain->lockForUpdate();
        }

        return $queryLain->first();
    }

    private function pastikanManajer(?User $approver): User
    {
        $pengguna = $approver ?? Auth::user();

        if (! $pengguna instanceof User || ! $pengguna->hasRole(Peran::MANAJER_AKUNTANSI)) {
            throw new AuthorizationException('Hanya Manajer Accounting yang dapat menyetujui atau menolak opname.');
        }

        return $pengguna;
    }

    private function toleransiPersen(): string
    {
        $nilai = trim((string) config('senju.opname_toleransi_persen', '2'));

        if (! preg_match('/^\d+(\.\d+)?$/', $nilai)) {
            return '2.0000';
        }

        return bcadd($nilai, '0', 4);
    }
}
