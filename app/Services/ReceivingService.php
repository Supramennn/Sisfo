<?php

namespace App\Services;

use App\Enums\PeriodeStatus;
use App\Enums\StatusBayar;
use App\Enums\StatusPo;
use App\Enums\TipeMutasi;
use App\Events\TransaksiTerposting;
use App\Models\Batch;
use App\Models\GoodsReceipt;
use App\Models\GrItem;
use App\Models\Item;
use App\Models\Period;
use App\Models\PurchaseOrder;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\Warehouse;
use App\Support\Desimal;
use App\Support\Format;
use App\Support\NomorDokumen;
use App\Support\Uang;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class ReceivingService
{
    /**
     * @return array<int, string> qty sisa per id_item
     */
    public function sisaPerItem(PurchaseOrder $po): array
    {
        $diterima = [];

        $rows = GrItem::query()
            ->whereHas('gr', fn ($q) => $q->where('id_po', $po->id_po))
            ->get(['id_item', 'qty_diterima']);

        foreach ($rows as $row) {
            $id = (int) $row->id_item;
            $diterima[$id] = bcadd($diterima[$id] ?? '0', (string) $row->qty_diterima, 3);
        }

        $sisa = [];
        foreach ($po->items as $item) {
            $id = (int) $item->id_item;
            $sisa[$id] = bcsub((string) $item->qty, $diterima[$id] ?? '0', 3);
        }

        return $sisa;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function simpanPenerimaan(array $data): GoodsReceipt
    {
        return DB::transaction(function () use ($data) {
            $idPo = (int) ($data['id_po'] ?? 0);
            $po = PurchaseOrder::query()->lockForUpdate()->with(['items.item'])->find($idPo);

            if (! $po) {
                throw new InvalidArgumentException('Purchase order tidak ditemukan.');
            }

            if (! $po->status->bisaDiterima()) {
                throw new DomainException('Penerimaan hanya dapat dicatat untuk PO berstatus DIKIRIM atau SEBAGIAN.');
            }

            try {
                $tglTerima = CarbonImmutable::parse((string) ($data['tgl_terima'] ?? ''));
            } catch (\Throwable) {
                throw new InvalidArgumentException('Tanggal terima tidak valid.');
            }
            $tglTerimaString = $tglTerima->toDateString();

            $periode = Period::query()
                ->where('bulan', $tglTerima->month)
                ->where('tahun', $tglTerima->year)
                ->first();

            if ($periode && $periode->status === PeriodeStatus::TUTUP) {
                throw new DomainException('Periode '.Format::bulan($tglTerima->month).' '.$tglTerima->year.' sudah ditutup. Penerimaan tidak dapat dicatat.');
            }

            $idWarehouse = (int) ($data['id_warehouse'] ?? 0);
            if (! Warehouse::query()->whereKey($idWarehouse)->exists()) {
                throw new InvalidArgumentException('Lokasi simpan tidak ditemukan.');
            }

            $idUser = (int) ($data['id_user'] ?? Auth::id());
            if ($idUser <= 0 || ! User::query()->whereKey($idUser)->exists()) {
                throw new InvalidArgumentException('Pengguna pencatat penerimaan tidak ditemukan.');
            }

            $noFaktur = trim((string) ($data['no_faktur_supplier'] ?? ''));
            if ($noFaktur === '' || mb_strlen($noFaktur) > 80) {
                throw new InvalidArgumentException('No. faktur supplier wajib diisi, maksimal 80 karakter.');
            }

            $suhu = Desimal::normalisasi($data['suhu_terima'] ?? '', 'Suhu terima', 2, true);
            $batasSuhu = Desimal::normalisasi((string) config('senju.suhu_terima_maks_c', 5), 'Batas suhu', 2, true);

            if (bccomp($suhu, $batasSuhu, 2) === 1) {
                throw new DomainException("Suhu terima {$suhu} °C melebihi batas {$batasSuhu} °C. Penerimaan tidak dapat disimpan.");
            }

            $inputItems = [];
            foreach (($data['items'] ?? []) as $line) {
                $id = (int) ($line['id_item'] ?? 0);
                if (isset($inputItems[$id])) {
                    throw new InvalidArgumentException('Item yang sama tidak boleh muncul lebih dari sekali.');
                }
                $inputItems[$id] = $line;
            }

            $poItems = $po->items->keyBy('id_item');

            foreach (array_keys($inputItems) as $id) {
                if (! $poItems->has($id)) {
                    throw new InvalidArgumentException('Ada item yang tidak termasuk dalam PO.');
                }
            }

            $sisaMap = $this->sisaPerItem($po);
            $barisDiproses = [];

            foreach ($poItems as $idItem => $poItem) {
                if (! array_key_exists($idItem, $inputItems)) {
                    continue;
                }

                $line = $inputItems[$idItem];
                $nama = $poItem->item->nama;
                $satuan = $poItem->item->satuan_beli;
                $qtyTerima = Desimal::normalisasi($line['qty_diterima'] ?? '0', 'Qty diterima', 3);
                $qtyTolak = Desimal::normalisasi($line['qty_ditolak'] ?? '0', 'Qty ditolak', 3);

                if (bccomp($qtyTerima, '0', 3) === -1 || bccomp($qtyTolak, '0', 3) === -1) {
                    throw new InvalidArgumentException('Qty tidak boleh negatif.');
                }

                if (bccomp($qtyTerima, '0', 3) === 0 && bccomp($qtyTolak, '0', 3) === 0) {
                    continue;
                }

                $sisa = $sisaMap[$idItem] ?? (string) $poItem->qty;
                $totalQty = bcadd($qtyTerima, $qtyTolak, 3);

                if (bccomp($totalQty, $sisa, 3) === 1) {
                    if (bccomp($qtyTerima, $sisa, 3) === 1) {
                        throw new DomainException("Qty diterima {$nama} melebihi sisa PO. Sisa yang dapat diterima: ".Format::qty($sisa, $satuan).'.');
                    }

                    throw new DomainException("Qty diterima dan ditolak untuk {$nama} melebihi sisa PO. Sisa: ".Format::qty($sisa, $satuan).'.');
                }

                $noBatch = trim((string) ($line['no_batch'] ?? ''));
                $alasan = trim((string) ($line['alasan_tolak'] ?? ''));
                $tglKedaluwarsa = null;

                if (bccomp($qtyTerima, '0', 3) === 1) {
                    if ($noBatch === '' || mb_strlen($noBatch) > 80) {
                        throw new InvalidArgumentException("No. batch {$nama} wajib diisi, maksimal 80 karakter.");
                    }

                    if (empty($line['tgl_kedaluwarsa'])) {
                        throw new InvalidArgumentException("Tanggal kedaluwarsa {$nama} wajib diisi.");
                    }

                    try {
                        $kedaluwarsa = CarbonImmutable::parse((string) $line['tgl_kedaluwarsa']);
                    } catch (\Throwable) {
                        throw new InvalidArgumentException("Tanggal kedaluwarsa {$nama} tidak valid.");
                    }

                    if ($kedaluwarsa->toDateString() <= $tglTerimaString) {
                        throw new InvalidArgumentException("Tanggal kedaluwarsa {$nama} harus setelah tanggal terima.");
                    }

                    $tglKedaluwarsa = $kedaluwarsa->toDateString();
                }

                if (bccomp($qtyTolak, '0', 3) === 1 && $alasan === '') {
                    throw new InvalidArgumentException("Alasan penolakan {$nama} wajib diisi.");
                }

                if (mb_strlen($alasan) > 255) {
                    throw new InvalidArgumentException("Alasan penolakan {$nama} maksimal 255 karakter.");
                }

                $barisDiproses[] = [
                    'id_item' => (int) $idItem,
                    'nama' => $nama,
                    'kategori' => $poItem->item->kategori->value,
                    'qty_diterima' => $qtyTerima,
                    'qty_ditolak' => $qtyTolak,
                    'harga_satuan' => Uang::normalisasi((string) $poItem->harga, 2),
                    'alasan_tolak' => $alasan !== '' ? $alasan : null,
                    'no_batch' => $noBatch,
                    'tgl_kedaluwarsa' => $tglKedaluwarsa,
                ];
            }

            if ($barisDiproses === []) {
                throw new InvalidArgumentException('Isi minimal satu qty diterima atau ditolak.');
            }

            $receipt = GoodsReceipt::create([
                'no_gr' => NomorDokumen::berikutnya('GR', 'goods_receipts', 'no_gr', 'tgl_terima', $tglTerimaString),
                'id_po' => $po->id_po,
                'id_warehouse' => $idWarehouse,
                'id_user' => $idUser,
                'tgl_terima' => $tglTerimaString,
                'no_faktur_supplier' => $noFaktur,
                'suhu_terima' => $suhu,
                'status_bayar' => StatusBayar::BELUM_LUNAS->value,
            ]);

            $saatIni = now();
            $nominalKategori = [];

            foreach ($barisDiproses as $baris) {
                $grItem = $receipt->items()->create([
                    'id_item' => $baris['id_item'],
                    'qty_diterima' => $baris['qty_diterima'],
                    'qty_ditolak' => $baris['qty_ditolak'],
                    'harga_satuan' => $baris['harga_satuan'],
                    'alasan_tolak' => $baris['alasan_tolak'],
                ]);

                if (bccomp($baris['qty_diterima'], '0', 3) !== 1) {
                    continue;
                }

                $batch = Batch::create([
                    'id_item' => $baris['id_item'],
                    'id_gr_item' => $grItem->id_gr_item,
                    'no_batch' => $baris['no_batch'],
                    'tgl_terima' => $tglTerimaString,
                    'tgl_kedaluwarsa' => $baris['tgl_kedaluwarsa'],
                    'qty_awal' => $baris['qty_diterima'],
                    'harga_satuan' => $baris['harga_satuan'],
                ]);

                $saldo = DB::table('stock_balances')
                    ->where('id_warehouse', $idWarehouse)
                    ->where('id_batch', $batch->id_batch)
                    ->first();

                if ($saldo) {
                    DB::table('stock_balances')
                        ->where('id_warehouse', $idWarehouse)
                        ->where('id_batch', $batch->id_batch)
                        ->update([
                            'qty' => bcadd((string) $saldo->qty, $baris['qty_diterima'], 3),
                            'updated_at' => $saatIni,
                        ]);
                } else {
                    DB::table('stock_balances')->insert([
                        'id_warehouse' => $idWarehouse,
                        'id_batch' => $batch->id_batch,
                        'qty' => $baris['qty_diterima'],
                        'created_at' => $saatIni,
                        'updated_at' => $saatIni,
                    ]);
                }

                $nilaiBaris = Uang::kali($baris['qty_diterima'], $baris['harga_satuan']);
                $nominalKategori[$baris['kategori']] = bcadd($nominalKategori[$baris['kategori']] ?? '0.00', $nilaiBaris, 2);

                StockMovement::create([
                    'tgl' => $tglTerimaString,
                    'id_item' => $baris['id_item'],
                    'id_batch' => $batch->id_batch,
                    'id_warehouse' => $idWarehouse,
                    'tipe_mutasi' => TipeMutasi::GR->value,
                    'qty' => $baris['qty_diterima'],
                    'nilai' => $nilaiBaris,
                    'ref_tipe' => 'GR',
                    'ref_id' => $receipt->id_gr,
                ]);

                $item = Item::query()->lockForUpdate()->findOrFail($baris['id_item']);
                $item->update(['harga_beli_terakhir' => $baris['harga_satuan']]);
            }

            $barisJurnal = [];
            foreach ($nominalKategori as $kategori => $nominal) {
                if (bccomp($nominal, '0', 2) === 1) {
                    $barisJurnal[] = [
                        'event' => 'penerimaan_barang',
                        'konteks' => $kategori,
                        'nominal' => $nominal,
                    ];
                }
            }

            if ($barisJurnal !== []) {
                TransaksiTerposting::dispatch(
                    'GR',
                    (int) $receipt->id_gr,
                    $tglTerimaString,
                    $idUser,
                    "Penerimaan barang {$receipt->no_gr}",
                    $barisJurnal,
                );
            }

            $sisaSetelah = $this->sisaPerItem($po->fresh('items'));
            $adaDiterima = false;
            $semuaSelesai = true;

            foreach ($po->items as $poItem) {
                $sisaQty = $sisaSetelah[(int) $poItem->id_item] ?? (string) $poItem->qty;

                if (bccomp($sisaQty, (string) $poItem->qty, 3) === -1) {
                    $adaDiterima = true;
                }
                if (bccomp($sisaQty, '0', 3) === 1) {
                    $semuaSelesai = false;
                }
            }

            $statusBaru = $semuaSelesai
                ? StatusPo::SELESAI
                : ($adaDiterima ? StatusPo::SEBAGIAN : $po->status);

            if ($statusBaru !== $po->status) {
                $po->update(['status' => $statusBaru->value]);
            }

            return $receipt->fresh(['po', 'warehouse', 'user', 'items.item', 'items.batches']);
        });
    }
}
