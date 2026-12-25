<?php

namespace App\Services;

use App\Enums\AkunTipe;
use App\Enums\StatusSale;
use App\Enums\TipeMutasi;
use App\Models\Item;
use App\Models\Period;
use App\Support\Format;
use App\Support\Uang;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

class ReportService
{
    /**
     * @return array{awal: string, akhir: string, label: string}
     */
    public function rentangPeriode(Period $period): array
    {
        $awal = sprintf('%04d-%02d-01', $period->tahun, $period->bulan);

        return [
            'awal' => $awal,
            'akhir' => CarbonImmutable::parse($awal)->endOfMonth()->toDateString(),
            'label' => Format::bulan($period->bulan).' '.$period->tahun,
        ];
    }

    /**
     * @return array{awal: string, akhir: string, label: string, pendapatan: array<int, array{id_akun: int, kode: string, nama: string, saldo: string}>, total_pendapatan: string, beban: array<int, array{id_akun: int, kode: string, nama: string, saldo: string}>, total_beban: string, laba: string}
     */
    public function labaRugi(Period $period): array
    {
        $rentang = $this->rentangPeriode($period);
        // Jurnal penutup dan baliknya tidak boleh mengubah laporan laba rugi periode.
        $akun = $this->akumulasiAkun($rentang['awal'], $rentang['akhir'], true);
        $pendapatan = [];
        $beban = [];
        $totalPendapatan = '0.00';
        $totalBeban = '0.00';

        foreach ($akun as $row) {
            if ($row['tipe'] === AkunTipe::PENDAPATAN->value) {
                $saldo = bcsub($row['kredit'], $row['debit'], 2);
                if (bccomp($saldo, '0', 2) === 0) {
                    continue;
                }
                $pendapatan[] = $this->barisAkun($row, $saldo);
                $totalPendapatan = bcadd($totalPendapatan, $saldo, 2);
            } elseif ($row['tipe'] === AkunTipe::BEBAN->value) {
                $saldo = bcsub($row['debit'], $row['kredit'], 2);
                if (bccomp($saldo, '0', 2) === 0) {
                    continue;
                }
                $beban[] = $this->barisAkun($row, $saldo);
                $totalBeban = bcadd($totalBeban, $saldo, 2);
            }
        }

        return [
            'awal' => $rentang['awal'],
            'akhir' => $rentang['akhir'],
            'label' => $rentang['label'],
            'pendapatan' => $pendapatan,
            'total_pendapatan' => $totalPendapatan,
            'beban' => $beban,
            'total_beban' => $totalBeban,
            'laba' => bcsub($totalPendapatan, $totalBeban, 2),
        ];
    }

    /**
     * Neraca bersifat kumulatif sampai akhir periode dan memasukkan laba berjalan
     * ke ekuitas agar persamaan aset = kewajiban + ekuitas tetap terpenuhi.
     *
     * @return array{akhir: string, aset: array<int, array{id_akun: int, kode: string, nama: string, saldo: string}>, total_aset: string, kewajiban: array<int, array{id_akun: int, kode: string, nama: string, saldo: string}>, total_kewajiban: string, ekuitas: array<int, array{id_akun: int|null, kode: string, nama: string, saldo: string}>, total_ekuitas: string, total_kewajiban_ekuitas: string, laba_berjalan: string, seimbang: bool}
     */
    public function neraca(Period $period): array
    {
        $rentang = $this->rentangPeriode($period);
        $akun = $this->akumulasiAkun(null, $rentang['akhir']);
        $aset = [];
        $kewajiban = [];
        $ekuitas = [];
        $totalAset = '0.00';
        $totalKewajiban = '0.00';
        $totalEkuitasAkun = '0.00';
        $totalPendapatan = '0.00';
        $totalBeban = '0.00';

        foreach ($akun as $row) {
            switch ($row['tipe']) {
                case AkunTipe::ASET->value:
                    $saldo = bcsub($row['debit'], $row['kredit'], 2);
                    if (bccomp($saldo, '0', 2) !== 0) {
                        $aset[] = $this->barisAkun($row, $saldo);
                    }
                    $totalAset = bcadd($totalAset, $saldo, 2);
                    break;

                case AkunTipe::KEWAJIBAN->value:
                    $saldo = bcsub($row['kredit'], $row['debit'], 2);
                    if (bccomp($saldo, '0', 2) !== 0) {
                        $kewajiban[] = $this->barisAkun($row, $saldo);
                    }
                    $totalKewajiban = bcadd($totalKewajiban, $saldo, 2);
                    break;

                case AkunTipe::EKUITAS->value:
                    $saldo = bcsub($row['kredit'], $row['debit'], 2);
                    if (bccomp($saldo, '0', 2) !== 0) {
                        $ekuitas[] = $this->barisAkun($row, $saldo);
                    }
                    $totalEkuitasAkun = bcadd($totalEkuitasAkun, $saldo, 2);
                    break;

                case AkunTipe::PENDAPATAN->value:
                    $totalPendapatan = bcadd($totalPendapatan, bcsub($row['kredit'], $row['debit'], 2), 2);
                    break;

                case AkunTipe::BEBAN->value:
                    $totalBeban = bcadd($totalBeban, bcsub($row['debit'], $row['kredit'], 2), 2);
                    break;
            }
        }

        $labaBerjalan = bcsub($totalPendapatan, $totalBeban, 2);
        $ekuitas[] = [
            'id_akun' => null,
            'kode' => '',
            'nama' => 'Laba Berjalan (Belum Ditutup)',
            'saldo' => $labaBerjalan,
        ];
        $totalEkuitas = bcadd($totalEkuitasAkun, $labaBerjalan, 2);
        $totalKewajibanEkuitas = bcadd($totalKewajiban, $totalEkuitas, 2);

        return [
            'akhir' => $rentang['akhir'],
            'aset' => $aset,
            'total_aset' => $totalAset,
            'kewajiban' => $kewajiban,
            'total_kewajiban' => $totalKewajiban,
            'ekuitas' => $ekuitas,
            'total_ekuitas' => $totalEkuitas,
            'total_kewajiban_ekuitas' => $totalKewajibanEkuitas,
            'laba_berjalan' => $labaBerjalan,
            'seimbang' => bccomp($totalAset, $totalKewajibanEkuitas, 2) === 0,
        ];
    }

    /**
     * @return array{item: Item, awal: string, akhir: string, label: string, saldo_awal_qty: string, saldo_awal_nilai: string, rows: array<int, array<string, mixed>>, saldo_akhir_qty: string, saldo_akhir_nilai: string}
     */
    public function kartuStok(Period $period, int $idItem, ?int $idWarehouse = null): array
    {
        $item = Item::query()->find($idItem);
        if (! $item) {
            throw new InvalidArgumentException('Item kartu stok tidak ditemukan.');
        }

        $rentang = $this->rentangPeriode($period);
        $awal = $rentang['awal'];
        $akhir = $rentang['akhir'];

        $awalRows = DB::table('stock_movements')
            ->where('id_item', $idItem)
            ->where('tgl', '<', $awal)
            ->when($idWarehouse, fn ($q) => $q->where('id_warehouse', $idWarehouse))
            ->select(['qty', 'nilai'])
            ->get();

        $saldoQty = '0.000';
        $saldoNilai = '0.00';
        foreach ($awalRows as $row) {
            $saldoQty = bcadd($saldoQty, (string) $row->qty, 3);
            $saldoNilai = bcadd($saldoNilai, (string) $row->nilai, 2);
        }

        $saldoAwalQty = $saldoQty;
        $saldoAwalNilai = $saldoNilai;

        $movements = DB::table('stock_movements as m')
            ->leftJoin('batches as b', 'b.id_batch', '=', 'm.id_batch')
            ->leftJoin('warehouses as w', 'w.id_warehouse', '=', 'm.id_warehouse')
            ->where('m.id_item', $idItem)
            ->whereBetween('m.tgl', [$awal, $akhir])
            ->when($idWarehouse, fn ($q) => $q->where('m.id_warehouse', $idWarehouse))
            ->orderBy('m.tgl')
            ->orderBy('m.id_mutasi')
            ->select([
                'm.id_mutasi', 'm.tgl', 'm.tipe_mutasi', 'm.qty', 'm.nilai',
                'm.ref_tipe', 'm.ref_id', 'b.no_batch', 'w.nama as warehouse',
            ])
            ->get();

        $rows = [];
        foreach ($movements as $row) {
            $saldoQty = bcadd($saldoQty, (string) $row->qty, 3);
            $saldoNilai = bcadd($saldoNilai, (string) $row->nilai, 2);
            $tipe = TipeMutasi::tryFrom((string) $row->tipe_mutasi);

            $rows[] = [
                'id_mutasi' => (int) $row->id_mutasi,
                'tgl' => (string) $row->tgl,
                'tipe_mutasi' => (string) $row->tipe_mutasi,
                'tipe_label' => $tipe?->label() ?? (string) $row->tipe_mutasi,
                'no_batch' => (string) ($row->no_batch ?? '-'),
                'warehouse' => (string) ($row->warehouse ?? '-'),
                'ref_tipe' => (string) $row->ref_tipe,
                'ref_id' => (int) $row->ref_id,
                'qty' => (string) $row->qty,
                'nilai' => (string) $row->nilai,
                'saldo_qty' => $saldoQty,
                'saldo_nilai' => $saldoNilai,
            ];
        }

        return [
            'item' => $item,
            'awal' => $awal,
            'akhir' => $akhir,
            'label' => $rentang['label'],
            'saldo_awal_qty' => $saldoAwalQty,
            'saldo_awal_nilai' => $saldoAwalNilai,
            'rows' => $rows,
            'saldo_akhir_qty' => $saldoQty,
            'saldo_akhir_nilai' => $saldoNilai,
        ];
    }

    /**
     * @return array{label: string, rows: array<int, array{id_menu: int, nama: string, qty: string, omzet: string, hpp: string, margin: string}>, total_qty: string, total_omzet: string, total_hpp: string, total_margin: string}
     */
    public function hppPerMenu(Period $period): array
    {
        $rentang = $this->rentangPeriode($period);
        $rows = DB::table('sale_items as si')
            ->join('sales as s', 's.id_sale', '=', 'si.id_sale')
            ->join('menus as m', 'm.id_menu', '=', 'si.id_menu')
            ->whereBetween('s.tgl', [$rentang['awal'], $rentang['akhir']])
            ->where('s.status', StatusSale::SELESAI->value)
            ->select(['m.id_menu', 'm.nama', 'si.qty', 'si.harga', 'si.hpp'])
            ->get();

        $hasil = [];
        foreach ($rows as $row) {
            $id = (int) $row->id_menu;
            $hasil[$id] ??= [
                'id_menu' => $id,
                'nama' => (string) $row->nama,
                'qty' => '0.000',
                'omzet' => '0.00',
                'hpp' => '0.00',
                'margin' => '0.00',
            ];
            $hasil[$id]['qty'] = bcadd($hasil[$id]['qty'], (string) $row->qty, 3);
            $hasil[$id]['omzet'] = bcadd($hasil[$id]['omzet'], Uang::kali((string) $row->qty, (string) $row->harga), 2);
            $hasil[$id]['hpp'] = bcadd($hasil[$id]['hpp'], (string) $row->hpp, 2);
        }

        $retur = DB::table('sale_return_items as sri')
            ->join('sale_returns as r', 'r.id_sale_return', '=', 'sri.id_sale_return')
            ->join('sale_items as si', 'si.id_sale_item', '=', 'sri.id_sale_item')
            ->join('menus as m', 'm.id_menu', '=', 'si.id_menu')
            ->whereBetween('r.tgl', [$rentang['awal'], $rentang['akhir']])
            ->select(['m.id_menu', 'm.nama', 'sri.qty', 'sri.harga', 'sri.hpp'])
            ->get();

        foreach ($retur as $row) {
            $id = (int) $row->id_menu;
            $hasil[$id] ??= [
                'id_menu' => $id,
                'nama' => (string) $row->nama,
                'qty' => '0.000',
                'omzet' => '0.00',
                'hpp' => '0.00',
                'margin' => '0.00',
            ];
            $hasil[$id]['qty'] = bcsub($hasil[$id]['qty'], (string) $row->qty, 3);
            $hasil[$id]['omzet'] = bcsub($hasil[$id]['omzet'], Uang::kali((string) $row->qty, (string) $row->harga), 2);
            $hasil[$id]['hpp'] = bcsub($hasil[$id]['hpp'], (string) $row->hpp, 2);
        }

        $hasil = array_filter($hasil, fn (array $baris) => bccomp($baris['qty'], '0', 3) !== 0
            || bccomp($baris['omzet'], '0', 2) !== 0
            || bccomp($baris['hpp'], '0', 2) !== 0);

        $totalQty = '0.000';
        $totalOmzet = '0.00';
        $totalHpp = '0.00';
        $totalMargin = '0.00';

        foreach ($hasil as &$baris) {
            $baris['margin'] = bcsub($baris['omzet'], $baris['hpp'], 2);
            $totalQty = bcadd($totalQty, $baris['qty'], 3);
            $totalOmzet = bcadd($totalOmzet, $baris['omzet'], 2);
            $totalHpp = bcadd($totalHpp, $baris['hpp'], 2);
            $totalMargin = bcadd($totalMargin, $baris['margin'], 2);
        }
        unset($baris);

        $daftar = array_values($hasil);
        usort($daftar, fn (array $a, array $b) => strcasecmp($a['nama'], $b['nama']));

        return [
            'label' => $rentang['label'],
            'rows' => $daftar,
            'total_qty' => $totalQty,
            'total_omzet' => $totalOmzet,
            'total_hpp' => $totalHpp,
            'total_margin' => $totalMargin,
        ];
    }

    /**
     * @return array{judul: string, judul_sheet: string, subjudul: string, nama_berkas: string, headings: array<int, string>, rows: array<int, array<int, string|int>>}
     */
    public function siapkanEkspor(string $jenis, int $idPeriode, ?int $idItem = null, ?int $idWarehouse = null): array
    {
        $period = Period::query()->find($idPeriode);
        if (! $period) {
            throw new InvalidArgumentException('Periode laporan tidak ditemukan.');
        }

        $rentang = $this->rentangPeriode($period);

        return match ($jenis) {
            'laba_rugi' => $this->eksporLabaRugi($period, $rentang),
            'neraca' => $this->eksporNeraca($period),
            'kartu_stok' => $this->eksporKartuStok($period, $rentang, $idItem, $idWarehouse),
            'hpp_menu' => $this->eksporHppMenu($period, $rentang),
            default => throw new InvalidArgumentException('Jenis laporan tidak dikenal.'),
        };
    }

    /**
     * @param  array{awal: string, akhir: string, label: string}  $rentang
     * @return array{judul: string, judul_sheet: string, subjudul: string, nama_berkas: string, headings: array<int, string>, rows: array<int, array<int, string|int>>}
     */
    private function eksporLabaRugi(Period $period, array $rentang): array
    {
        $laporan = $this->labaRugi($period);
        $rows = [['', 'Pendapatan', '']];
        foreach ($laporan['pendapatan'] as $baris) {
            $rows[] = [$baris['kode'], $baris['nama'], $baris['saldo']];
        }
        $rows[] = ['', 'Total Pendapatan', $laporan['total_pendapatan']];
        $rows[] = ['', '', ''];
        $rows[] = ['', 'Beban', ''];
        foreach ($laporan['beban'] as $baris) {
            $rows[] = [$baris['kode'], $baris['nama'], $baris['saldo']];
        }
        $rows[] = ['', 'Total Beban', $laporan['total_beban']];
        $rows[] = ['', '', ''];
        $rows[] = ['', 'Laba (Rugi) Bersih', $laporan['laba']];

        return [
            'judul' => 'Laporan Laba Rugi',
            'judul_sheet' => 'Laba Rugi',
            'subjudul' => 'Periode '.$rentang['label'],
            'nama_berkas' => 'laba-rugi-'.Str::slug($rentang['label']),
            'headings' => ['Kode', 'Akun', 'Jumlah'],
            'rows' => $rows,
        ];
    }

    /**
     * @return array{judul: string, judul_sheet: string, subjudul: string, nama_berkas: string, headings: array<int, string>, rows: array<int, array<int, string|int>>}
     */
    private function eksporNeraca(Period $period): array
    {
        $laporan = $this->neraca($period);
        $rows = [];
        foreach ($laporan['aset'] as $baris) {
            $rows[] = ['Aset', $baris['kode'], $baris['nama'], $baris['saldo']];
        }
        $rows[] = ['', '', 'Total Aset', $laporan['total_aset']];
        $rows[] = ['', '', '', ''];
        foreach ($laporan['kewajiban'] as $baris) {
            $rows[] = ['Kewajiban', $baris['kode'], $baris['nama'], $baris['saldo']];
        }
        $rows[] = ['', '', 'Total Kewajiban', $laporan['total_kewajiban']];
        $rows[] = ['', '', '', ''];
        foreach ($laporan['ekuitas'] as $baris) {
            $rows[] = ['Ekuitas', $baris['kode'], $baris['nama'], $baris['saldo']];
        }
        $rows[] = ['', '', 'Total Ekuitas', $laporan['total_ekuitas']];
        $rows[] = ['', '', '', ''];
        $rows[] = ['', '', 'Total Kewajiban dan Ekuitas', $laporan['total_kewajiban_ekuitas']];
        $rows[] = ['', '', 'Status', $laporan['seimbang'] ? 'Seimbang' : 'Tidak seimbang'];

        return [
            'judul' => 'Laporan Neraca',
            'judul_sheet' => 'Neraca',
            'subjudul' => 'Per '.Format::tanggal($laporan['akhir']),
            'nama_berkas' => 'neraca-per-'.Str::slug(Format::tanggal($laporan['akhir'])),
            'headings' => ['Kelompok', 'Kode', 'Akun', 'Saldo'],
            'rows' => $rows,
        ];
    }

    /**
     * @param  array{awal: string, akhir: string, label: string}  $rentang
     * @return array{judul: string, judul_sheet: string, subjudul: string, nama_berkas: string, headings: array<int, string>, rows: array<int, array<int, string|int>>}
     */
    private function eksporKartuStok(Period $period, array $rentang, ?int $idItem, ?int $idWarehouse): array
    {
        if (! $idItem) {
            throw new InvalidArgumentException('Item kartu stok wajib dipilih.');
        }

        $laporan = $this->kartuStok($period, $idItem, $idWarehouse);
        $rows = [['Saldo awal', '', '', '', '', '', $laporan['saldo_awal_qty'], $laporan['saldo_awal_nilai']]];
        foreach ($laporan['rows'] as $baris) {
            $rows[] = [
                $baris['tgl'],
                $baris['tipe_label'],
                $baris['no_batch'],
                $baris['warehouse'],
                $baris['qty'],
                $baris['nilai'],
                $baris['saldo_qty'],
                $baris['saldo_nilai'],
            ];
        }
        $rows[] = ['Saldo akhir', '', '', '', '', '', $laporan['saldo_akhir_qty'], $laporan['saldo_akhir_nilai']];

        $subjudul = 'Periode '.$rentang['label'].' | Satuan '.$laporan['item']->satuan_beli;
        $namaBerkas = 'kartu-stok-'.Str::slug($laporan['item']->nama).'-'.Str::slug($rentang['label']);
        if ($idWarehouse) {
            $warehouse = DB::table('warehouses')->where('id_warehouse', $idWarehouse)->value('nama');
            if ($warehouse) {
                $subjudul .= ' | Lokasi '.$warehouse;
                $namaBerkas .= '-'.Str::slug((string) $warehouse);
            }
        }

        return [
            'judul' => 'Kartu Stok '.$laporan['item']->nama,
            'judul_sheet' => 'Kartu Stok',
            'subjudul' => $subjudul,
            'nama_berkas' => $namaBerkas,
            'headings' => ['Tanggal', 'Tipe', 'Batch', 'Lokasi', 'Qty', 'Nilai', 'Saldo Qty', 'Saldo Nilai'],
            'rows' => $rows,
        ];
    }

    /**
     * @param  array{awal: string, akhir: string, label: string}  $rentang
     * @return array{judul: string, judul_sheet: string, subjudul: string, nama_berkas: string, headings: array<int, string>, rows: array<int, array<int, string|int>>}
     */
    private function eksporHppMenu(Period $period, array $rentang): array
    {
        $laporan = $this->hppPerMenu($period);
        $rows = [];
        foreach ($laporan['rows'] as $baris) {
            $rows[] = [$baris['nama'], $baris['qty'], $baris['omzet'], $baris['hpp'], $baris['margin']];
        }
        $rows[] = ['Total', $laporan['total_qty'], $laporan['total_omzet'], $laporan['total_hpp'], $laporan['total_margin']];

        return [
            'judul' => 'HPP per Menu',
            'judul_sheet' => 'HPP per Menu',
            'subjudul' => 'Periode '.$rentang['label'],
            'nama_berkas' => 'hpp-per-menu-'.Str::slug($rentang['label']),
            'headings' => ['Menu', 'Qty Terjual', 'Omzet', 'HPP', 'Margin'],
            'rows' => $rows,
        ];
    }

    /**
     * @return array<int, array{id_akun: int, kode: string, nama: string, tipe: string, debit: string, kredit: string}>
     */
    private function akumulasiAkun(?string $awal, ?string $akhir, bool $tanpaPenutupan = false): array
    {
        $query = DB::table('journal_lines as jl')
            ->join('journals as j', 'j.id_jurnal', '=', 'jl.id_jurnal')
            ->join('accounts as a', 'a.id_akun', '=', 'jl.id_akun')
            ->orderBy('a.kode')
            ->select(['a.id_akun', 'a.kode', 'a.nama', 'a.tipe', 'jl.debit', 'jl.kredit']);

        if ($awal !== null) {
            $query->where('j.tgl', '>=', $awal);
        }
        if ($akhir !== null) {
            $query->where('j.tgl', '<=', $akhir);
        }
        if ($tanpaPenutupan) {
            $query->whereNotIn('j.ref_tipe', [
                AccountingService::REF_TUTUP_PERIODE,
                AccountingService::REF_BALIK_TUTUP_PERIODE,
            ]);
        }

        $akun = [];
        foreach ($query->get() as $row) {
            $id = (int) $row->id_akun;
            $akun[$id] ??= [
                'id_akun' => $id,
                'kode' => (string) $row->kode,
                'nama' => (string) $row->nama,
                'tipe' => (string) $row->tipe,
                'debit' => '0.00',
                'kredit' => '0.00',
            ];
            $akun[$id]['debit'] = bcadd($akun[$id]['debit'], (string) $row->debit, 2);
            $akun[$id]['kredit'] = bcadd($akun[$id]['kredit'], (string) $row->kredit, 2);
        }

        return array_values($akun);
    }

    /**
     * @param  array{id_akun: int, kode: string, nama: string, tipe: string, debit: string, kredit: string}  $row
     * @return array{id_akun: int, kode: string, nama: string, saldo: string}
     */
    private function barisAkun(array $row, string $saldo): array
    {
        return [
            'id_akun' => $row['id_akun'],
            'kode' => $row['kode'],
            'nama' => $row['nama'],
            'saldo' => $saldo,
        ];
    }
}
