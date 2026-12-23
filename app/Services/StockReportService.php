<?php

namespace App\Services;

use App\Models\Item;
use App\Models\StockMovement;
use App\Models\Warehouse;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class StockReportService
{
    /**
     * Ringkasan mutasi per item dan lokasi: saldo awal, masuk, stok akhir, dan keluar pada rentang tanggal.
     *
     * @param  array{id_warehouse?: int|string|null, dari?: string|null, sampai?: string|null}  $filter
     * @return array{dari: string, sampai: string, rows: array<int, array<string, mixed>>, totals: array{opening: string, in: string, stock: string, out: string}}
     */
    public function laporanOpname(array $filter = []): array
    {
        $dari = $this->tanggal($filter['dari'] ?? null, CarbonImmutable::now()->startOfMonth());
        $sampai = $this->tanggal($filter['sampai'] ?? null, CarbonImmutable::now());

        if ($dari > $sampai) {
            throw new InvalidArgumentException('Tanggal mulai laporan tidak boleh setelah tanggal akhir.');
        }

        $idWarehouse = ! empty($filter['id_warehouse']) ? (int) $filter['id_warehouse'] : null;

        $pasangan = [];

        $mutasiRows = DB::table('stock_movements')
            ->whereDate('tgl', '<=', $sampai)
            ->when($idWarehouse, fn ($q) => $q->where('id_warehouse', $idWarehouse))
            ->get(['id_item', 'id_warehouse', 'tgl', 'qty']);

        foreach ($mutasiRows as $row) {
            $kunci = $row->id_item.'-'.$row->id_warehouse;
            $pasangan[$kunci] ??= [
                'id_item' => (int) $row->id_item,
                'id_warehouse' => (int) $row->id_warehouse,
                'opening' => '0.000',
                'in' => '0.000',
                'out' => '0.000',
            ];

            $tgl = CarbonImmutable::parse((string) $row->tgl)->toDateString();
            $qty = bcadd((string) $row->qty, '0', 3);

            if ($tgl < $dari) {
                $pasangan[$kunci]['opening'] = bcadd($pasangan[$kunci]['opening'], $qty, 3);
            } elseif (bccomp($qty, '0', 3) === 1) {
                $pasangan[$kunci]['in'] = bcadd($pasangan[$kunci]['in'], $qty, 3);
            } else {
                $pasangan[$kunci]['out'] = bcadd($pasangan[$kunci]['out'], ltrim($qty, '-'), 3);
            }
        }

        $saldoRows = DB::table('stock_balances')
            ->when($idWarehouse, fn ($q) => $q->where('id_warehouse', $idWarehouse))
            ->get(['id_batch', 'id_warehouse', 'qty']);

        if ($saldoRows->isNotEmpty()) {
            $batchItem = DB::table('batches')
                ->whereIn('id_batch', $saldoRows->pluck('id_batch')->unique()->all())
                ->pluck('id_item', 'id_batch');

            foreach ($saldoRows as $saldo) {
                $idItem = (int) ($batchItem[$saldo->id_batch] ?? 0);
                if ($idItem <= 0) {
                    continue;
                }

                $kunci = $idItem.'-'.$saldo->id_warehouse;
                $pasangan[$kunci] ??= [
                    'id_item' => $idItem,
                    'id_warehouse' => (int) $saldo->id_warehouse,
                    'opening' => '0.000',
                    'in' => '0.000',
                    'out' => '0.000',
                ];
            }
        }

        $items = Item::withTrashed()->whereIn('id_item', array_column($pasangan, 'id_item'))->get()->keyBy('id_item');
        $warehouses = Warehouse::withTrashed()->whereIn('id_warehouse', array_column($pasangan, 'id_warehouse'))->get()->keyBy('id_warehouse');

        $rows = [];
        $totalOpening = '0.000';
        $totalIn = '0.000';
        $totalOut = '0.000';

        foreach ($pasangan as $data) {
            $opening = $data['opening'];
            $in = $data['in'];
            $out = $data['out'];
            $stock = bcsub(bcadd($opening, $in, 3), $out, 3);

            $item = $items[$data['id_item']] ?? null;
            $warehouse = $warehouses[$data['id_warehouse']] ?? null;

            $rows[] = [
                'id_item' => $data['id_item'],
                'id_warehouse' => $data['id_warehouse'],
                'kode' => (string) ($item?->kode ?? '-'),
                'nama' => (string) ($item?->nama ?? '-'),
                'satuan' => (string) ($item?->satuan_beli ?? ''),
                'warehouse' => (string) ($warehouse?->nama ?? '-'),
                'opening' => $opening,
                'in' => $in,
                'stock' => $stock,
                'out' => $out,
            ];

            $totalOpening = bcadd($totalOpening, $opening, 3);
            $totalIn = bcadd($totalIn, $in, 3);
            $totalOut = bcadd($totalOut, $out, 3);
        }

        usort($rows, fn (array $a, array $b) => strcasecmp($a['nama'], $b['nama']) ?: strcasecmp($a['warehouse'], $b['warehouse']));

        return [
            'dari' => $dari,
            'sampai' => $sampai,
            'rows' => $rows,
            'totals' => [
                'opening' => $totalOpening,
                'in' => $totalIn,
                'stock' => bcsub(bcadd($totalOpening, $totalIn, 3), $totalOut, 3),
                'out' => $totalOut,
            ],
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function mutasiRincian(int $idItem, int $idWarehouse, string $dari, string $sampai): array
    {
        return StockMovement::query()
            ->with('batch')
            ->where('id_item', $idItem)
            ->where('id_warehouse', $idWarehouse)
            ->whereDate('tgl', '>=', $dari)
            ->whereDate('tgl', '<=', $sampai)
            ->orderBy('tgl')
            ->orderBy('id_mutasi')
            ->get()
            ->map(fn (StockMovement $movement) => [
                'id_mutasi' => (int) $movement->id_mutasi,
                'tgl' => $movement->tgl?->toDateString() ?? '',
                'tipe' => $movement->tipe_mutasi->label(),
                'no_batch' => $movement->batch?->no_batch ?? '-',
                'qty' => (string) $movement->qty,
                'nilai' => (string) $movement->nilai,
            ])
            ->all();
    }

    private function tanggal(?string $nilai, CarbonImmutable $default): string
    {
        if ($nilai === null || trim($nilai) === '') {
            return $default->toDateString();
        }

        try {
            return CarbonImmutable::parse($nilai)->toDateString();
        } catch (\Throwable) {
            throw new InvalidArgumentException('Tanggal laporan tidak valid.');
        }
    }
}
