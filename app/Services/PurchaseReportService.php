<?php

namespace App\Services;

use App\Enums\StatusPenerimaan;
use App\Models\GoodsReceipt;
use App\Models\PurchaseOrder;
use App\Support\Uang;
use Carbon\CarbonImmutable;

class PurchaseReportService
{
    /**
     * @param  array{id_supplier?: int|string|null, status?: string|null, dari?: string|null, sampai?: string|null}  $filter
     * @return array{rows: array<int, array<string, mixed>>, total_po: int, total_qty_po: string, total_diterima: string, total_ditolak: string, total_sisa: string, total_nilai_po: string, total_nilai_sisa: string}
     */
    public function analisisPo(array $filter = []): array
    {
        $orders = PurchaseOrder::query()
            ->with(['supplier', 'items.item', 'receipts' => fn ($q) => $q->where('status', StatusPenerimaan::SELESAI->value), 'receipts.items'])
            ->when(! empty($filter['id_supplier']), fn ($q) => $q->where('id_supplier', (int) $filter['id_supplier']))
            ->when(! empty($filter['status']), fn ($q) => $q->where('status', (string) $filter['status']))
            ->when(! empty($filter['dari']), fn ($q) => $q->whereDate('tgl_po', '>=', (string) $filter['dari']))
            ->when(! empty($filter['sampai']), fn ($q) => $q->whereDate('tgl_po', '<=', (string) $filter['sampai']))
            ->orderByDesc('tgl_po')
            ->orderByDesc('id_po')
            ->get();

        $rows = [];
        $totalQtyPo = '0.000';
        $totalDiterima = '0.000';
        $totalDitolak = '0.000';
        $totalSisa = '0.000';
        $totalNilaiPo = '0.00';
        $totalNilaiSisa = '0.00';

        foreach ($orders as $po) {
            $diterimaMap = [];
            $ditolakMap = [];

            foreach ($po->receipts as $receipt) {
                foreach ($receipt->items as $grItem) {
                    $idItem = (int) $grItem->id_item;
                    $diterimaMap[$idItem] = bcadd($diterimaMap[$idItem] ?? '0', (string) $grItem->qty_diterima, 3);
                    $ditolakMap[$idItem] = bcadd($ditolakMap[$idItem] ?? '0', (string) $grItem->qty_ditolak, 3);
                }
            }

            foreach ($po->items as $poItem) {
                $idItem = (int) $poItem->id_item;
                $qtyPo = bcadd((string) $poItem->qty, '0', 3);
                $diterima = $diterimaMap[$idItem] ?? '0.000';
                $ditolak = $ditolakMap[$idItem] ?? '0.000';
                $sisa = bcsub($qtyPo, $diterima, 3);
                if (bccomp($sisa, '0', 3) === -1) {
                    $sisa = '0.000';
                }
                $nilaiSisa = Uang::kali($sisa, (string) $poItem->harga);

                $rows[] = [
                    'id_po' => (int) $po->id_po,
                    'no_po' => (string) $po->no_po,
                    'tgl_po' => $po->tgl_po?->toDateString() ?? '',
                    'supplier' => (string) ($po->supplier?->nama ?? '-'),
                    'status' => $po->status->value,
                    'status_label' => $po->status->label(),
                    'status_badge' => $po->status->badgeClass(),
                    'id_item' => $idItem,
                    'kode' => (string) ($poItem->item?->kode ?? '-'),
                    'nama' => (string) ($poItem->item?->nama ?? '-'),
                    'satuan' => (string) ($poItem->item?->satuan_beli ?? ''),
                    'qty_po' => $qtyPo,
                    'qty_diterima' => $diterima,
                    'qty_ditolak' => $ditolak,
                    'sisa' => $sisa,
                    'harga' => (string) $poItem->harga,
                    'subtotal' => (string) $poItem->subtotal,
                    'nilai_sisa' => $nilaiSisa,
                ];

                $totalQtyPo = bcadd($totalQtyPo, $qtyPo, 3);
                $totalDiterima = bcadd($totalDiterima, $diterima, 3);
                $totalDitolak = bcadd($totalDitolak, $ditolak, 3);
                $totalSisa = bcadd($totalSisa, $sisa, 3);
                $totalNilaiSisa = bcadd($totalNilaiSisa, $nilaiSisa, 2);
            }

            $totalNilaiPo = bcadd($totalNilaiPo, (string) $po->total, 2);
        }

        return [
            'rows' => $rows,
            'total_po' => $orders->count(),
            'total_qty_po' => $totalQtyPo,
            'total_diterima' => $totalDiterima,
            'total_ditolak' => $totalDitolak,
            'total_sisa' => $totalSisa,
            'total_nilai_po' => $totalNilaiPo,
            'total_nilai_sisa' => $totalNilaiSisa,
        ];
    }

    /**
     * @param  array{id_supplier?: int|string|null, status?: string|null, dari?: string|null, sampai?: string|null}  $filter
     * @return array{rows: array<int, array<string, mixed>>, total_po: int, total_nilai: string, total_qty_diterima: string, total_nilai_diterima: string}
     */
    public function laporanPo(array $filter = []): array
    {
        $orders = PurchaseOrder::query()
            ->with(['supplier', 'items', 'receipts' => fn ($q) => $q->where('status', StatusPenerimaan::SELESAI->value), 'receipts.items'])
            ->when(! empty($filter['id_supplier']), fn ($q) => $q->where('id_supplier', (int) $filter['id_supplier']))
            ->when(! empty($filter['status']), fn ($q) => $q->where('status', (string) $filter['status']))
            ->when(! empty($filter['dari']), fn ($q) => $q->whereDate('tgl_po', '>=', (string) $filter['dari']))
            ->when(! empty($filter['sampai']), fn ($q) => $q->whereDate('tgl_po', '<=', (string) $filter['sampai']))
            ->orderByDesc('tgl_po')
            ->orderByDesc('id_po')
            ->get();

        $rows = [];
        $totalNilai = '0.00';
        $totalQtyDiterima = '0.000';
        $totalNilaiDiterima = '0.00';

        foreach ($orders as $po) {
            $qtyDiterima = '0.000';
            $nilaiDiterima = '0.00';

            foreach ($po->receipts as $receipt) {
                foreach ($receipt->items as $grItem) {
                    $qty = (string) $grItem->qty_diterima;
                    $qtyDiterima = bcadd($qtyDiterima, $qty, 3);
                    $nilaiDiterima = bcadd($nilaiDiterima, Uang::kali($qty, (string) $grItem->harga_satuan), 2);
                }
            }

            $rows[] = [
                'id_po' => (int) $po->id_po,
                'no_po' => (string) $po->no_po,
                'tgl_po' => $po->tgl_po?->toDateString() ?? '',
                'tgl_dibutuhkan' => $po->tgl_dibutuhkan?->toDateString() ?? '',
                'supplier' => (string) ($po->supplier?->nama ?? '-'),
                'status' => $po->status->value,
                'status_label' => $po->status->label(),
                'status_badge' => $po->status->badgeClass(),
                'jumlah_item' => $po->items->count(),
                'jumlah_penerimaan' => $po->receipts->count(),
                'qty_diterima' => $qtyDiterima,
                'nilai_diterima' => $nilaiDiterima,
                'total' => (string) $po->total,
            ];

            $totalNilai = bcadd($totalNilai, (string) $po->total, 2);
            $totalQtyDiterima = bcadd($totalQtyDiterima, $qtyDiterima, 3);
            $totalNilaiDiterima = bcadd($totalNilaiDiterima, $nilaiDiterima, 2);
        }

        return [
            'rows' => $rows,
            'total_po' => $orders->count(),
            'total_nilai' => $totalNilai,
            'total_qty_diterima' => $totalQtyDiterima,
            'total_nilai_diterima' => $totalNilaiDiterima,
        ];
    }

    /**
     * @param  array{id_supplier?: int|string|null}  $filter
     * @return array{rows: array<int, array<string, mixed>>, ringkasan: array<int, array<string, mixed>>, total: array<string, string>, tanggal: string, buckets: array<string, string>}
     */
    public function purchaseAging(array $filter = []): array
    {
        $buckets = [
            'belum' => 'Belum jatuh tempo',
            '1_30' => '1-30 hari',
            '31_60' => '31-60 hari',
            '61_90' => '61-90 hari',
            'lebih_90' => '>90 hari',
        ];

        $receipts = GoodsReceipt::query()
            ->with(['po.supplier', 'items', 'payments'])
            ->where('status', StatusPenerimaan::SELESAI->value)
            ->when(! empty($filter['id_supplier']), fn ($q) => $q->whereHas('po', fn ($sub) => $sub->where('id_supplier', (int) $filter['id_supplier'])))
            ->orderBy('tgl_terima')
            ->orderBy('id_gr')
            ->get();

        $hariIni = CarbonImmutable::now()->startOfDay();
        $rows = [];
        $ringkasan = [];
        $total = array_fill_keys(array_merge(array_keys($buckets), ['total']), '0.00');

        foreach ($receipts as $gr) {
            $totalGr = '0.00';
            foreach ($gr->items as $item) {
                $totalGr = bcadd($totalGr, Uang::kali((string) $item->qty_diterima, (string) $item->harga_satuan), 2);
            }

            $dibayar = '0.00';
            foreach ($gr->payments as $payment) {
                $dibayar = bcadd($dibayar, (string) $payment->jumlah, 2);
            }

            $sisa = bcsub($totalGr, $dibayar, 2);
            if (bccomp($sisa, '0', 2) !== 1) {
                continue;
            }

            $supplier = $gr->po?->supplier;
            $idSupplier = (int) ($supplier?->id_supplier ?? 0);
            $termin = (int) ($supplier?->termin_hari ?? 0);
            $jatuhTempo = CarbonImmutable::parse($gr->tgl_terima->toDateString())->addDays($termin);
            $terlambat = $jatuhTempo->lt($hariIni) ? (int) $jatuhTempo->diffInDays($hariIni) : 0;

            $bucket = 'belum';
            if ($terlambat > 0) {
                $bucket = $terlambat <= 30 ? '1_30' : ($terlambat <= 60 ? '31_60' : ($terlambat <= 90 ? '61_90' : 'lebih_90'));
            }

            $rows[] = [
                'id_gr' => (int) $gr->id_gr,
                'no_gr' => (string) $gr->no_gr,
                'no_po' => (string) ($gr->po?->no_po ?? '-'),
                'id_supplier' => $idSupplier,
                'supplier' => (string) ($supplier?->nama ?? '-'),
                'tgl_terima' => $gr->tgl_terima->toDateString(),
                'jatuh_tempo' => $jatuhTempo->toDateString(),
                'total' => $totalGr,
                'dibayar' => $dibayar,
                'sisa' => $sisa,
                'terlambat' => $terlambat,
                'bucket' => $bucket,
                'bucket_label' => $buckets[$bucket],
            ];

            $kunci = $idSupplier > 0 ? (string) $idSupplier : 'supplier-'.$rows[count($rows) - 1]['supplier'];
            $ringkasan[$kunci] ??= [
                'id_supplier' => $idSupplier,
                'supplier' => (string) ($supplier?->nama ?? '-'),
                'belum' => '0.00',
                '1_30' => '0.00',
                '31_60' => '0.00',
                '61_90' => '0.00',
                'lebih_90' => '0.00',
                'total' => '0.00',
            ];
            $ringkasan[$kunci][$bucket] = bcadd($ringkasan[$kunci][$bucket], $sisa, 2);
            $ringkasan[$kunci]['total'] = bcadd($ringkasan[$kunci]['total'], $sisa, 2);
            $total[$bucket] = bcadd($total[$bucket], $sisa, 2);
            $total['total'] = bcadd($total['total'], $sisa, 2);
        }

        usort($ringkasan, fn (array $a, array $b) => strcasecmp($a['supplier'], $b['supplier']));

        return [
            'rows' => $rows,
            'ringkasan' => array_values($ringkasan),
            'total' => $total,
            'tanggal' => $hariIni->toDateString(),
            'buckets' => $buckets,
        ];
    }
}
