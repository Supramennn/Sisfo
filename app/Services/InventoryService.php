<?php

namespace App\Services;

use App\Enums\ItemKategori;
use App\Enums\PeriodeStatus;
use App\Enums\TipeMutasi;
use App\Models\Batch;
use App\Models\Item;
use App\Models\Period;
use App\Models\StockMovement;
use App\Models\Warehouse;
use App\Support\Desimal;
use App\Support\Format;
use App\Support\Kedaluwarsa;
use App\Support\Uang;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class InventoryService
{
    /**
     * Alokasi FEFO: kedaluwarsa terdekat lebih dulu, hanya batch bersaldo dan belum kedaluwarsa.
     *
     * @return array<int, array{id_batch: int, id_item: int, no_batch: string, tgl_kedaluwarsa: string, tgl_terima: string, harga_satuan: string, qty: string}>
     */
    public function alokasiFefo(
        int $idWarehouse,
        int $idItem,
        string $qty,
        ?CarbonImmutable $pada = null,
        bool $kunci = false,
        bool $termasukKedaluwarsa = false,
        bool $wajibCukup = true,
    ): array {
        $qty = Desimal::normalisasi($qty, 'Qty', 3);
        if (bccomp($qty, '0', 3) !== 1) {
            throw new InvalidArgumentException('Qty alokasi harus lebih dari 0.');
        }

        $pada ??= CarbonImmutable::now();
        $query = DB::table('stock_balances as sb')
            ->join('batches as b', 'b.id_batch', '=', 'sb.id_batch')
            ->where('sb.id_warehouse', $idWarehouse)
            ->where('b.id_item', $idItem)
            ->where('sb.qty', '>', 0)
            ->when(! $termasukKedaluwarsa, fn ($q) => $q->where('b.tgl_kedaluwarsa', '>=', $pada->toDateString()))
            ->orderBy('b.tgl_kedaluwarsa')
            ->orderBy('b.tgl_terima')
            ->orderBy('b.id_batch')
            ->select([
                'b.id_batch', 'b.id_item', 'b.no_batch', 'b.tgl_kedaluwarsa',
                'b.tgl_terima', 'b.harga_satuan', 'sb.qty as saldo',
            ]);

        if ($kunci) {
            $query->lockForUpdate();
        }

        $rows = $query->get();
        $tersedia = '0.000';

        foreach ($rows as $row) {
            $tersedia = bcadd($tersedia, (string) $row->saldo, 3);
        }

        if ($wajibCukup && bccomp($tersedia, $qty, 3) === -1) {
            $this->lemparStokKurang($idWarehouse, $idItem, 'Tersedia '.$this->teksTersedia($idItem, $tersedia));
        }

        $sisa = $qty;
        $hasil = [];

        foreach ($rows as $row) {
            if (bccomp($sisa, '0', 3) !== 1) {
                break;
            }

            $saldo = (string) $row->saldo;
            $ambil = bccomp($saldo, $sisa, 3) >= 0 ? $sisa : $saldo;

            $hasil[] = [
                'id_batch' => (int) $row->id_batch,
                'id_item' => (int) $row->id_item,
                'no_batch' => (string) $row->no_batch,
                'tgl_kedaluwarsa' => (string) $row->tgl_kedaluwarsa,
                'tgl_terima' => (string) $row->tgl_terima,
                'harga_satuan' => (string) $row->harga_satuan,
                'qty' => $ambil,
            ];

            $sisa = bcsub($sisa, $ambil, 3);
        }

        return $hasil;
    }

    public function stokTersedia(int $idWarehouse, int $idItem, ?CarbonImmutable $pada = null): string
    {
        $pada ??= CarbonImmutable::now();

        $rows = DB::table('stock_balances as sb')
            ->join('batches as b', 'b.id_batch', '=', 'sb.id_batch')
            ->where('sb.id_warehouse', $idWarehouse)
            ->where('b.id_item', $idItem)
            ->where('sb.qty', '>', 0)
            ->where('b.tgl_kedaluwarsa', '>=', $pada->toDateString())
            ->pluck('sb.qty');

        $total = '0.000';
        foreach ($rows as $qty) {
            $total = bcadd($total, (string) $qty, 3);
        }

        return $total;
    }

    public function totalStokItemDiWarehouse(int $idItem, int $idWarehouse): string
    {
        $rows = DB::table('stock_balances as sb')
            ->join('batches as b', 'b.id_batch', '=', 'sb.id_batch')
            ->where('b.id_item', $idItem)
            ->where('sb.id_warehouse', $idWarehouse)
            ->pluck('sb.qty');

        $total = '0.000';
        foreach ($rows as $qty) {
            $total = bcadd($total, (string) $qty, 3);
        }

        return $total;
    }

    public function saldoBatch(int $idWarehouse, int $idBatch): string
    {
        $qty = DB::table('stock_balances')
            ->where('id_warehouse', $idWarehouse)
            ->where('id_batch', $idBatch)
            ->value('qty');

        return bcadd((string) ($qty ?? '0'), '0', 3);
    }

    public function tambahStok(int $idWarehouse, int $idBatch, string $qty): void
    {
        $qty = Desimal::normalisasi($qty, 'Qty', 3);
        if (bccomp($qty, '0', 3) !== 1) {
            throw new InvalidArgumentException('Qty penambahan stok harus lebih dari 0.');
        }

        $saatIni = now();
        $saldo = DB::table('stock_balances')
            ->where('id_warehouse', $idWarehouse)
            ->where('id_batch', $idBatch)
            ->lockForUpdate()
            ->first();

        if ($saldo) {
            DB::table('stock_balances')
                ->where('id_warehouse', $idWarehouse)
                ->where('id_batch', $idBatch)
                ->update([
                    'qty' => bcadd((string) $saldo->qty, $qty, 3),
                    'updated_at' => $saatIni,
                ]);

            return;
        }

        DB::table('stock_balances')->insert([
            'id_warehouse' => $idWarehouse,
            'id_batch' => $idBatch,
            'qty' => $qty,
            'created_at' => $saatIni,
            'updated_at' => $saatIni,
        ]);
    }

    public function kurangiStok(int $idWarehouse, int $idBatch, string $qty): void
    {
        $qty = Desimal::normalisasi($qty, 'Qty', 3);
        if (bccomp($qty, '0', 3) !== 1) {
            throw new InvalidArgumentException('Qty pengurangan stok harus lebih dari 0.');
        }

        $saldo = DB::table('stock_balances')
            ->where('id_warehouse', $idWarehouse)
            ->where('id_batch', $idBatch)
            ->lockForUpdate()
            ->first();

        $tersedia = $saldo ? (string) $saldo->qty : '0.000';

        if (bccomp($tersedia, $qty, 3) === -1) {
            $batch = Batch::query()->with('item')->find($idBatch);
            $warehouse = Warehouse::query()->find($idWarehouse);
            $nama = $batch?->item?->nama ?? 'bahan';
            $noBatch = $batch?->no_batch ?? '-';
            $satuan = $batch?->item?->satuan_beli ?? '';
            $lokasi = $warehouse?->nama ?? 'lokasi';

            throw new DomainException("Stok {$nama} batch {$noBatch} di {$lokasi} tidak cukup. Tersedia ".Format::qty($tersedia, $satuan).'.');
        }

        $sisa = bcsub($tersedia, $qty, 3);
        if (bccomp($sisa, '0', 3) === -1) {
            throw new DomainException('Stok tidak boleh negatif.');
        }

        DB::table('stock_balances')
            ->where('id_warehouse', $idWarehouse)
            ->where('id_batch', $idBatch)
            ->update([
                'qty' => $sisa,
                'updated_at' => now(),
            ]);
    }

    public function nilaiMutasi(string $qtyBertanda, string $hargaSatuan): string
    {
        $negatif = str_starts_with($qtyBertanda, '-');
        $nilai = Uang::kali(ltrim($qtyBertanda, '-'), $hargaSatuan);

        if (bccomp($nilai, '0', 2) === 0) {
            return '0.00';
        }

        return $negatif ? '-'.$nilai : $nilai;
    }

    public function nilaiPersediaan(): string
    {
        $rows = DB::table('stock_balances as sb')
            ->join('batches as b', 'b.id_batch', '=', 'sb.id_batch')
            ->where('sb.qty', '>', 0)
            ->select(['sb.qty', 'b.harga_satuan'])
            ->get();

        $total = '0.00';
        foreach ($rows as $row) {
            $total = bcadd($total, Uang::kali((string) $row->qty, (string) $row->harga_satuan), 2);
        }

        return $total;
    }

    public function catatMutasi(
        string $tgl,
        int $idItem,
        int $idBatch,
        int $idWarehouse,
        TipeMutasi $tipe,
        string $qtyBertanda,
        string $nilaiBertanda,
        string $refTipe,
        int $refId
    ): StockMovement {
        return StockMovement::create([
            'tgl' => $tgl,
            'id_item' => $idItem,
            'id_batch' => $idBatch,
            'id_warehouse' => $idWarehouse,
            'tipe_mutasi' => $tipe->value,
            'qty' => $qtyBertanda,
            'nilai' => $nilaiBertanda,
            'ref_tipe' => $refTipe,
            'ref_id' => $refId,
        ]);
    }

    public function pastikanPeriodeBuka(CarbonImmutable $tanggal, string $dokumen): void
    {
        $periode = Period::query()
            ->where('bulan', $tanggal->month)
            ->where('tahun', $tanggal->year)
            ->first();

        if ($periode && $periode->status === PeriodeStatus::TUTUP) {
            throw new DomainException('Periode '.Format::bulan($tanggal->month).' '.$tanggal->year.' sudah ditutup. '.$dokumen.' tidak dapat dicatat.');
        }
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    public function peringatanKedaluwarsa(?int $idWarehouse = null, ?ItemKategori $kategori = null): Collection
    {
        $sekarang = CarbonImmutable::now();
        $batas = $sekarang->startOfDay()
            ->addDays((int) ceil(Kedaluwarsa::ambangJamMaksimum() / 24))
            ->toDateString();

        $rows = DB::table('stock_balances as sb')
            ->join('batches as b', 'b.id_batch', '=', 'sb.id_batch')
            ->join('items as i', 'i.id_item', '=', 'b.id_item')
            ->join('warehouses as w', 'w.id_warehouse', '=', 'sb.id_warehouse')
            ->where('sb.qty', '>', 0)
            ->where('b.tgl_kedaluwarsa', '<=', $batas)
            ->whereNull('i.deleted_at')
            ->whereNull('w.deleted_at')
            ->when($idWarehouse, fn ($q) => $q->where('sb.id_warehouse', $idWarehouse))
            ->when($kategori, fn ($q) => $q->where('i.kategori', $kategori->value))
            ->orderBy('b.tgl_kedaluwarsa')
            ->orderBy('b.tgl_terima')
            ->select([
                'sb.id_warehouse', 'sb.id_batch', 'sb.qty', 'w.nama as warehouse',
                'i.id_item', 'i.kode', 'i.nama', 'i.satuan_beli',
                'b.no_batch', 'b.tgl_kedaluwarsa',
            ])
            ->get();

        $hasil = [];

        foreach ($rows as $row) {
            $status = Kedaluwarsa::status((string) $row->tgl_kedaluwarsa, $sekarang);

            if ($status['level'] === Kedaluwarsa::AMAN) {
                continue;
            }

            $hasil[] = [
                'id_warehouse' => (int) $row->id_warehouse,
                'id_batch' => (int) $row->id_batch,
                'id_item' => (int) $row->id_item,
                'kode' => (string) $row->kode,
                'nama' => (string) $row->nama,
                'satuan_beli' => (string) $row->satuan_beli,
                'warehouse' => (string) $row->warehouse,
                'no_batch' => (string) $row->no_batch,
                'tgl_kedaluwarsa' => (string) $row->tgl_kedaluwarsa,
                'qty' => (string) $row->qty,
                'level' => $status['level'],
                'label' => Kedaluwarsa::label($status['level'], $status['jam']),
                'badge_class' => Kedaluwarsa::badgeClass($status['level']),
            ];
        }

        return collect($hasil);
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    public function peringatanStokMinimum(?ItemKategori $kategori = null, ?int $idWarehouse = null): Collection
    {
        $items = Item::query()
            ->where('aktif', true)
            ->when($kategori, fn ($q) => $q->where('kategori', $kategori->value))
            ->orderBy('nama')
            ->get();

        if ($items->isEmpty()) {
            return collect();
        }

        $rows = DB::table('stock_balances as sb')
            ->join('batches as b', 'b.id_batch', '=', 'sb.id_batch')
            ->join('warehouses as w', 'w.id_warehouse', '=', 'sb.id_warehouse')
            ->where('sb.qty', '>', 0)
            ->whereNull('w.deleted_at')
            ->when($idWarehouse, fn ($q) => $q->where('sb.id_warehouse', $idWarehouse))
            ->whereIn('b.id_item', $items->pluck('id_item'))
            ->select(['b.id_item', 'sb.qty'])
            ->get();

        $totalPerItem = [];
        foreach ($rows as $row) {
            $id = (int) $row->id_item;
            $totalPerItem[$id] = bcadd($totalPerItem[$id] ?? '0.000', (string) $row->qty, 3);
        }

        $hasil = [];

        foreach ($items as $item) {
            if (bccomp((string) $item->stok_min, '0', 3) !== 1) {
                continue;
            }

            $stokBeli = $totalPerItem[$item->id_item] ?? '0.000';
            $stokPakai = bcmul($stokBeli, (string) $item->konversi, 6);

            if (bccomp($stokPakai, (string) $item->stok_min, 6) !== -1) {
                continue;
            }

            $hasil[] = [
                'id_item' => (int) $item->id_item,
                'kode' => (string) $item->kode,
                'nama' => (string) $item->nama,
                'satuan_beli' => (string) $item->satuan_beli,
                'satuan_pakai' => (string) $item->satuan_pakai,
                'stok_beli' => $stokBeli,
                'stok_pakai' => bcadd($stokPakai, '0', 3),
                'stok_min' => (string) $item->stok_min,
            ];
        }

        return collect($hasil);
    }

    private function lemparStokKurang(int $idWarehouse, int $idItem, string $rincian): never
    {
        $item = Item::query()->withTrashed()->find($idItem);
        $warehouse = Warehouse::query()->withTrashed()->find($idWarehouse);
        $nama = $item?->nama ?? 'bahan';
        $lokasi = $warehouse?->nama ?? 'lokasi';

        throw new DomainException("Stok {$nama} di {$lokasi} tidak cukup. {$rincian}.");
    }

    private function teksTersedia(int $idItem, string $tersedia): string
    {
        $item = Item::query()->withTrashed()->find($idItem);

        return Format::qty($tersedia, $item?->satuan_beli ?? '');
    }
}
