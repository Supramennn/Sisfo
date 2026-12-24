<?php

namespace App\Console\Commands;

use App\Services\LegacyTransactionImportService;
use Illuminate\Console\Command;

class LegacyImportTransaksiCommand extends Command
{
    protected $signature = 'legacy:import-transaksi';

    protected $description = 'Impor transaksi legacy terpilih (jurnal, penjualan, saldo awal stok) ke tabel aplikasi';

    public function handle(LegacyTransactionImportService $service): int
    {
        $hasil = $service->imporSemua();

        $this->table(['Bagian', 'Keterangan'], [
            [
                'Periode baru',
                $hasil['periode']['baru'].' (sudah ada '.$hasil['periode']['sudah_ada'].')',
            ],
            [
                'Periode historis ditutup',
                (string) $hasil['periode_ditutup'],
            ],
            [
                'Jurnal baru',
                sprintf(
                    '%d (sudah ada %d, total nol dilewati %d, gagal %d)',
                    $hasil['jurnal']['baru'],
                    $hasil['jurnal']['sudah_ada'],
                    $hasil['jurnal']['total_nol'],
                    $hasil['jurnal']['gagal'],
                ),
            ],
            [
                'Jurnal dinormalisasi',
                sprintf(
                    '%d header total negatif, %d baris negatif, %d baris nol, %d penyesuaian pembulatan',
                    $hasil['jurnal']['total_negatif'],
                    $hasil['jurnal']['baris_negatif'],
                    $hasil['jurnal']['baris_nol'],
                    $hasil['jurnal']['disesuaikan_pembulatan'],
                ),
            ],
            [
                'Penjualan baru',
                sprintf(
                    '%d (sudah ada %d, gagal %d, total nol %d, tanpa metode bayar %d)',
                    $hasil['penjualan']['baru'],
                    $hasil['penjualan']['sudah_ada'],
                    $hasil['penjualan']['gagal'],
                    $hasil['penjualan']['total_nol'],
                    $hasil['penjualan']['tanpa_metode'],
                ),
            ],
            [
                'Saldo awal stok',
                sprintf(
                    'status %s, opname %s, PO %d, GR %d, batch %d, mutasi %d, gagal %d',
                    $hasil['saldo_awal']['status'],
                    $hasil['saldo_awal']['opname'] ?? '-',
                    $hasil['saldo_awal']['purchase_orders'],
                    $hasil['saldo_awal']['goods_receipts'],
                    $hasil['saldo_awal']['batches'],
                    $hasil['saldo_awal']['stock_movements'],
                    $hasil['saldo_awal']['gagal'],
                ),
            ],
        ]);

        $metode = [];

        foreach ($hasil['penjualan']['metode_bayar'] as $nama => $jumlah) {
            $metode[] = [$nama, (string) $jumlah];
        }

        if ($metode !== []) {
            $this->table(['Metode bayar penjualan', 'Jumlah'], $metode);
        }

        $anomali = $hasil['anomali'];

        if ($anomali !== []) {
            $baris = [];

            foreach ($anomali as $kode => $data) {
                $baris[] = [
                    $kode,
                    (string) $data['jumlah'],
                    json_encode($data['contoh'], JSON_UNESCAPED_UNICODE),
                ];
            }

            $this->table(['Anomali', 'Jumlah', 'Contoh (maks 5)'], $baris);
        }

        $gagal = $hasil['jurnal']['gagal']
            + $hasil['penjualan']['gagal']
            + $hasil['saldo_awal']['gagal'];

        if ($gagal > 0) {
            $this->error("Impor transaksi legacy selesai dengan {$gagal} baris gagal. Periksa tabel anomali di atas dan log aplikasi.");

            return self::FAILURE;
        }

        $this->info('Impor transaksi legacy selesai tanpa baris gagal.');

        return self::SUCCESS;
    }
}
