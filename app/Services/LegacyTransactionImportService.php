<?php

namespace App\Services;

use App\Enums\MetodeBayar;
use App\Enums\PeriodeStatus;
use App\Enums\StatusBayar;
use App\Enums\StatusPo;
use App\Enums\StatusSale;
use App\Enums\SumberJurnal;
use App\Enums\TipeMutasi;
use App\Models\Item;
use App\Models\LegacyIdMap;
use App\Models\Period;
use App\Models\User;
use App\Support\Uang;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class LegacyTransactionImportService
{
    /**
     * Impor transaksi legacy yang dipilih: jurnal, header penjualan, dan saldo awal stok.
     *
     * @return array<string, mixed>
     */
    public function imporSemua(): array
    {
        $pengguna = $this->penggunaImpor();
        $anomali = [];

        $hasil = [
            'periode' => $this->pastikanPeriode(),
            'jurnal' => $this->imporJurnal($pengguna, $anomali),
            'penjualan' => $this->imporPenjualan($pengguna, $anomali),
            'saldo_awal' => $this->imporSaldoAwalStok($pengguna, $anomali),
        ];

        $adaGagal = ($hasil['jurnal']['gagal'] + $hasil['penjualan']['gagal'] + $hasil['saldo_awal']['gagal']) > 0;

        // Periode historis hanya ditutup bila tidak ada baris gagal, supaya baris yang
        // perlu diperbaiki masih dapat diimpor ulang setelah periode dibuka kembali.
        $hasil['periode_ditutup'] = $adaGagal ? 0 : $this->tutupPeriodeHistoris();
        $hasil['anomali'] = $anomali;

        return $hasil;
    }

    private function penggunaImpor(): User
    {
        $id = (int) config('legacy.import_user_id', 1);
        $pengguna = $id > 0 ? User::query()->find($id) : null;

        if ($pengguna === null) {
            throw new RuntimeException("Pengguna impor legacy id {$id} tidak ditemukan. Atur LEGACY_IMPORT_USER_ID.");
        }

        return $pengguna;
    }

    /**
     * @return array{baru: int, sudah_ada: int}
     */
    private function pastikanPeriode(): array
    {
        [$awal, $akhir] = $this->rentangPeriode();
        $ada = Period::query()
            ->get(['bulan', 'tahun'])
            ->keyBy(fn (Period $periode) => sprintf('%04d-%02d', $periode->tahun, $periode->bulan))
            ->all();
        $baru = [];
        $waktu = now();

        for ($bulan = $awal; $bulan->lte($akhir); $bulan = $bulan->addMonth()) {
            $kunci = $bulan->format('Y-m');

            if (isset($ada[$kunci])) {
                continue;
            }

            $baru[] = [
                'bulan' => $bulan->month,
                'tahun' => $bulan->year,
                'status' => PeriodeStatus::BUKA->value,
                'created_at' => $waktu,
                'updated_at' => $waktu,
            ];
        }

        if ($baru !== []) {
            DB::table('periods')->insert($baru);
        }

        return [
            'baru' => count($baru),
            'sudah_ada' => count($ada),
        ];
    }

    private function tutupPeriodeHistoris(): int
    {
        [, $akhir] = $this->rentangPeriode();

        return DB::table('periods')
            ->where(function ($query) use ($akhir) {
                $query->where('tahun', '<', $akhir->year)
                    ->orWhere(function ($sub) use ($akhir) {
                        $sub->where('tahun', $akhir->year)
                            ->where('bulan', '<', $akhir->month);
                    });
            })
            ->where('status', PeriodeStatus::BUKA->value)
            ->update([
                'status' => PeriodeStatus::TUTUP->value,
                'updated_at' => now(),
            ]);
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    private function rentangPeriode(): array
    {
        $awal = $this->bulanValid((string) config('legacy.periode_awal', '2016-01'), 'legacy.periode_awal');
        $akhir = $this->bulanValid((string) config('legacy.periode_akhir', '2026-12'), 'legacy.periode_akhir');

        if ($awal->gt($akhir)) {
            throw new RuntimeException('Rentang periode impor legacy tidak valid.');
        }

        return [$awal, $akhir];
    }

    private function bulanValid(string $nilai, string $kunci): CarbonImmutable
    {
        if (! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', trim($nilai))) {
            throw new RuntimeException("Konfigurasi {$kunci} harus berformat YYYY-MM.");
        }

        return CarbonImmutable::parse(trim($nilai).'-01')->startOfMonth();
    }

    /**
     * @param  array<string, array{jumlah: int, contoh: array<int, mixed>}>  $anomali
     * @return array<string, int>
     */
    private function imporJurnal(User $pengguna, array &$anomali): array
    {
        $hitung = [
            'baru' => 0,
            'sudah_ada' => 0,
            'total_nol' => 0,
            'gagal' => 0,
            'baris_negatif' => 0,
            'baris_nol' => 0,
            'disesuaikan_pembulatan' => 0,
            'total_negatif' => 0,
        ];

        $akunMap = LegacyIdMap::query()
            ->where('legacy_table', 'ms_coa')
            ->pluck('new_id', 'legacy_key')
            ->all();
        $periodeMap = $this->petaPeriode();
        $ukuranBatch = max(50, (int) config('legacy.impor_batch_size', 200));
        $toleransi = (string) config('legacy.jurnal_toleransi_pembulatan', '0.01');
        $refTipe = mb_substr((string) config('legacy.jurnal_ref_tipe', 'MIGRASI_LEGACY'), 0, 30);
        $prefixOtomatis = array_map(
            fn ($prefix) => strtoupper((string) $prefix),
            (array) config('legacy.jurnal_prefix_otomatis', ['JVA']),
        );

        $terakhir = null;

        while (true) {
            $query = DB::table('trx_jv_h')->orderBy('kd_jv')->limit($ukuranBatch);

            if ($terakhir !== null) {
                $query->where('kd_jv', '>', $terakhir);
            }

            $headers = $query->get();

            if ($headers->isEmpty()) {
                break;
            }

            $terakhir = (string) $headers->last()->kd_jv;
            $headersByKey = [];

            foreach ($headers as $header) {
                $kunci = $this->teks($header->kd_jv);

                if ($kunci === null) {
                    $hitung['gagal']++;
                    $this->tambahAnomali($anomali, 'jurnal_tanpa_kode', ['baris' => 'kd_jv kosong']);

                    continue;
                }

                $headersByKey[$kunci] = $header;
            }

            $keys = array_keys($headersByKey);

            if ($keys === []) {
                continue;
            }

            $petaAda = LegacyIdMap::query()
                ->where('legacy_table', 'trx_jv_h')
                ->whereIn('legacy_key', $keys)
                ->pluck('new_table', 'legacy_key')
                ->all();
            $perlu = [];

            foreach ($keys as $kunci) {
                if (isset($petaAda[$kunci])) {
                    $hitung['sudah_ada']++;

                    continue;
                }

                $perlu[] = $kunci;
            }

            if ($perlu === []) {
                continue;
            }

            $linesByJv = DB::table('trx_jv_det')
                ->whereIn('kd_jv', $perlu)
                ->orderBy('kd_jv')
                ->orderBy('nomor')
                ->get()
                ->groupBy('kd_jv');
            $journalAda = DB::table('journals')
                ->whereIn('no_jurnal', $perlu)
                ->pluck('no_jurnal')
                ->flip()
                ->all();

            $waktu = now();
            $inserts = [];
            $mapRows = [];
            $logs = [];
            $lineRows = [];

            foreach ($perlu as $kunci) {
                $header = $headersByKey[$kunci];
                $rawLines = $linesByJv->get($kunci, collect());
                $totalHeader = $this->desimal($header->total, 2);

                if (bccomp($totalHeader, '0', 2) === 0) {
                    $hitung['total_nol']++;
                    $mapRows[] = $this->barisPeta('trx_jv_h', $kunci, 'SKIP_TOTAL_NOL', 0, $waktu);
                    $this->tambahAnomali($anomali, 'jurnal_total_nol', ['kd_jv' => $kunci]);
                    $logs[] = [
                        'level' => 'info',
                        'message' => 'Jurnal legacy dilewati karena total nol.',
                        'context' => ['legacy_table' => 'trx_jv_h', 'kd_jv' => $kunci],
                    ];

                    foreach ($rawLines as $rawLine) {
                        if (bccomp($this->desimal($rawLine->debet, 2), '0', 2) !== 0
                            || bccomp($this->desimal($rawLine->kredit, 2), '0', 2) !== 0) {
                            $this->tambahAnomali(
                                $anomali,
                                'jurnal_total_nol_berisi_baris',
                                ['kd_jv' => $kunci],
                            );
                            break;
                        }
                    }

                    continue;
                }

                if (bccomp($totalHeader, '0', 2) === -1) {
                    // Total header negatif pada legacy hanya metadata; keseimbangan dihitung
                    // dari baris setelah normalisasi tanda.
                    $hitung['total_negatif']++;
                    $this->tambahAnomali($anomali, 'jurnal_total_negatif', [
                        'kd_jv' => $kunci,
                        'total' => $totalHeader,
                    ]);
                }

                if (mb_strlen($kunci) > 30) {
                    $hitung['gagal']++;
                    $this->gagalJurnal($kunci, 'Nomor jurnal melebihi 30 karakter.', $anomali, $logs);

                    continue;
                }

                if (isset($journalAda[$kunci])) {
                    $hitung['gagal']++;
                    $this->gagalJurnal($kunci, 'Nomor jurnal sudah dipakai di tabel journals.', $anomali, $logs);

                    continue;
                }

                try {
                    $tanggal = CarbonImmutable::parse((string) $header->tgl_trx);
                } catch (\Throwable) {
                    $hitung['gagal']++;
                    $this->gagalJurnal($kunci, 'Tanggal jurnal tidak valid.', $anomali, $logs);

                    continue;
                }

                if ($header->tgl_trx === null || trim((string) $header->tgl_trx) === '') {
                    $hitung['gagal']++;
                    $this->gagalJurnal($kunci, 'Tanggal jurnal kosong.', $anomali, $logs);

                    continue;
                }

                $kunciPeriode = $tanggal->format('Y-m');
                $periode = $periodeMap[$kunciPeriode] ?? null;

                if ($periode === null) {
                    $hitung['gagal']++;
                    $this->gagalJurnal($kunci, "Periode {$kunciPeriode} belum tersedia.", $anomali, $logs);

                    continue;
                }

                if ($periode->status !== PeriodeStatus::BUKA) {
                    $hitung['gagal']++;
                    $this->gagalJurnal($kunci, "Periode {$kunciPeriode} sudah TUTUP.", $anomali, $logs);

                    continue;
                }

                if ($rawLines->isEmpty()) {
                    $hitung['gagal']++;
                    $this->gagalJurnal($kunci, 'Jurnal tidak memiliki baris detail.', $anomali, $logs);

                    continue;
                }

                $lines = [];
                $totalDebit = '0.00';
                $totalKredit = '0.00';
                $negatifBaris = 0;
                $nolBaris = 0;
                $alasanGagal = null;

                foreach ($rawLines as $rawLine) {
                    $kodeAkun = $this->teks($rawLine->kd_coa);
                    $idAkun = $kodeAkun !== null ? ($akunMap[$kodeAkun] ?? null) : null;

                    if ($idAkun === null) {
                        $alasanGagal = 'Akun legacy '.($kodeAkun ?? '(kosong)').' belum dipetakan.';

                        break;
                    }

                    $debit = $this->desimal($rawLine->debet, 2);
                    $kredit = $this->desimal($rawLine->kredit, 2);

                    // Legacy kadang menulis nilai negatif di sisi debit/kredit; pindahkan ke sisi lawan.
                    if (bccomp($debit, '0', 2) === -1) {
                        $kredit = bcadd($kredit, bcmul($debit, '-1', 2), 2);
                        $debit = '0.00';
                        $negatifBaris++;
                    }

                    if (bccomp($kredit, '0', 2) === -1) {
                        $debit = bcadd($debit, bcmul($kredit, '-1', 2), 2);
                        $kredit = '0.00';
                        $negatifBaris++;
                    }

                    if (bccomp($debit, '0', 2) === 1 && bccomp($kredit, '0', 2) === 1) {
                        $alasanGagal = 'Satu baris memiliki debit dan kredit positif sekaligus.';

                        break;
                    }

                    if (bccomp($debit, '0', 2) === 0 && bccomp($kredit, '0', 2) === 0) {
                        $nolBaris++;

                        continue;
                    }

                    $lines[] = [
                        'id_akun' => (int) $idAkun,
                        'debit' => $debit,
                        'kredit' => $kredit,
                    ];
                    $totalDebit = bcadd($totalDebit, $debit, 2);
                    $totalKredit = bcadd($totalKredit, $kredit, 2);
                }

                if ($alasanGagal !== null) {
                    $hitung['gagal']++;
                    $this->gagalJurnal($kunci, $alasanGagal, $anomali, $logs);

                    continue;
                }

                if (count($lines) < 2) {
                    $hitung['gagal']++;
                    $this->gagalJurnal($kunci, 'Jurnal minimal memiliki dua baris bermakna.', $anomali, $logs);

                    continue;
                }

                if ($negatifBaris > 0) {
                    $hitung['baris_negatif'] += $negatifBaris;
                    $this->tambahAnomali(
                        $anomali,
                        'jurnal_baris_negatif',
                        ['kd_jv' => $kunci, 'baris' => $negatifBaris],
                        $negatifBaris,
                    );
                }

                if ($nolBaris > 0) {
                    $hitung['baris_nol'] += $nolBaris;
                    $this->tambahAnomali(
                        $anomali,
                        'jurnal_baris_nol',
                        ['kd_jv' => $kunci, 'baris' => $nolBaris],
                        $nolBaris,
                    );
                }

                $selisih = bcsub($totalDebit, $totalKredit, 2);

                if (bccomp($selisih, '0', 2) !== 0) {
                    $mutlak = ltrim($selisih, '-');

                    if (bccomp($mutlak, $toleransi, 2) <= 0) {
                        $sisi = bccomp($selisih, '0', 2) === 1 ? 'kredit' : 'debit';
                        $indeks = null;
                        $nilaiMaks = '0.00';

                        foreach ($lines as $i => $line) {
                            $nilai = $line[$sisi];

                            if ($indeks === null || bccomp($nilai, $nilaiMaks, 2) === 1) {
                                $indeks = $i;
                                $nilaiMaks = $nilai;
                            }
                        }

                        if ($indeks === null) {
                            $hitung['gagal']++;
                            $this->gagalJurnal($kunci, 'Tidak ada baris untuk penyesuaian pembulatan.', $anomali, $logs);

                            continue;
                        }

                        $lines[$indeks][$sisi] = bcadd($lines[$indeks][$sisi], $mutlak, 2);

                        if ($sisi === 'debit') {
                            $totalDebit = bcadd($totalDebit, $mutlak, 2);
                        } else {
                            $totalKredit = bcadd($totalKredit, $mutlak, 2);
                        }

                        $hitung['disesuaikan_pembulatan']++;
                        $this->tambahAnomali(
                            $anomali,
                            'jurnal_pembulatan',
                            ['kd_jv' => $kunci, 'selisih' => $mutlak, 'sisi' => $sisi],
                        );
                        $logs[] = [
                            'level' => 'warning',
                            'message' => 'Jurnal legacy disesuaikan karena selisih pembulatan.',
                            'context' => ['kd_jv' => $kunci, 'selisih' => $mutlak, 'sisi' => $sisi],
                        ];
                    } else {
                        $hitung['gagal']++;
                        $this->gagalJurnal($kunci, "Jurnal tidak seimbang: selisih {$selisih}.", $anomali, $logs);

                        continue;
                    }
                }

                if (bccomp($totalDebit, $totalKredit, 2) !== 0) {
                    $hitung['gagal']++;
                    $this->gagalJurnal($kunci, 'Jurnal tetap tidak seimbang setelah validasi.', $anomali, $logs);

                    continue;
                }

                $keterangan = $this->teks($header->ket)
                    ?? $this->teks($header->kd_doc)
                    ?? $kunci;
                $segmen = strtoupper(explode('/', $kunci, 2)[0]);

                $inserts[] = [
                    'no_jurnal' => $kunci,
                    'tgl' => $tanggal->toDateString(),
                    'id_periode' => (int) $periode->id_periode,
                    'ref_tipe' => $refTipe,
                    'ref_id' => 0,
                    'keterangan' => mb_substr($keterangan, 0, 255),
                    'sumber' => in_array($segmen, $prefixOtomatis, true)
                        ? SumberJurnal::OTOMATIS->value
                        : SumberJurnal::MANUAL->value,
                    'id_user' => $pengguna->id_user,
                    'lines' => $lines,
                ];
            }

            if ($inserts !== [] || $mapRows !== []) {
                DB::transaction(function () use (&$inserts, &$mapRows, &$lineRows, $waktu) {
                    foreach ($inserts as $data) {
                        $lines = $data['lines'];
                        unset($data['lines']);
                        $data['created_at'] = $waktu;
                        $data['updated_at'] = $waktu;
                        $idJurnal = (int) DB::table('journals')->insertGetId($data);

                        foreach ($lines as $line) {
                            $lineRows[] = [
                                'id_jurnal' => $idJurnal,
                                'id_akun' => $line['id_akun'],
                                'debit' => $line['debit'],
                                'kredit' => $line['kredit'],
                                'created_at' => $waktu,
                                'updated_at' => $waktu,
                            ];
                        }

                        $mapRows[] = $this->barisPeta(
                            'trx_jv_h',
                            (string) $data['no_jurnal'],
                            'journals',
                            $idJurnal,
                            $waktu,
                        );
                    }

                    if ($lineRows !== []) {
                        foreach (array_chunk($lineRows, 500) as $potongan) {
                            DB::table('journal_lines')->insert($potongan);
                        }
                    }

                    if ($mapRows !== []) {
                        DB::table('legacy_id_maps')->insert($mapRows);
                    }
                });
            }

            $hitung['baru'] += count($inserts);
            $this->catatLogs($logs);
        }

        return $hitung;
    }

    /**
     * @param  array<string, array{jumlah: int, contoh: array<int, mixed>}>  $anomali
     * @param  array<int, array{level: string, message: string, context: array<string, mixed>}>  $logs
     */
    private function gagalJurnal(string $kdJv, string $alasan, array &$anomali, array &$logs): void
    {
        $this->tambahAnomali($anomali, 'jurnal_gagal', ['kd_jv' => $kdJv, 'alasan' => $alasan]);
        $logs[] = [
            'level' => 'warning',
            'message' => 'Jurnal legacy gagal diimpor.',
            'context' => ['kd_jv' => $kdJv, 'alasan' => $alasan],
        ];
    }

    /**
     * @param  array<string, array{jumlah: int, contoh: array<int, mixed>}>  $anomali
     * @return array<string, mixed>
     */
    private function imporPenjualan(User $pengguna, array &$anomali): array
    {
        $hitung = [
            'baru' => 0,
            'sudah_ada' => 0,
            'gagal' => 0,
            'total_nol' => 0,
            'tanpa_metode' => 0,
            'metode_bayar' => [
                MetodeBayar::TUNAI->value => 0,
                MetodeBayar::KARTU->value => 0,
                MetodeBayar::QRIS->value => 0,
            ],
        ];

        $periodeMap = $this->petaPeriode();
        $ukuranBatch = max(50, (int) config('legacy.impor_batch_size', 200));
        $terakhir = null;

        while (true) {
            $query = DB::table('trx_penjualan_h')->orderBy('kd_penjualan')->limit($ukuranBatch);

            if ($terakhir !== null) {
                $query->where('kd_penjualan', '>', $terakhir);
            }

            $headers = $query->get();

            if ($headers->isEmpty()) {
                break;
            }

            $terakhir = (string) $headers->last()->kd_penjualan;
            $headersByKey = [];

            foreach ($headers as $header) {
                $kunci = $this->teks($header->kd_penjualan);

                if ($kunci === null) {
                    $hitung['gagal']++;
                    $this->tambahAnomali($anomali, 'penjualan_tanpa_kode', ['baris' => 'kd_penjualan kosong']);

                    continue;
                }

                $headersByKey[$kunci] = $header;
            }

            $keys = array_keys($headersByKey);

            if ($keys === []) {
                continue;
            }

            $petaAda = LegacyIdMap::query()
                ->where('legacy_table', 'trx_penjualan_h')
                ->whereIn('legacy_key', $keys)
                ->pluck('new_table', 'legacy_key')
                ->all();
            $perlu = [];

            foreach ($keys as $kunci) {
                if (isset($petaAda[$kunci])) {
                    $hitung['sudah_ada']++;

                    continue;
                }

                $perlu[] = $kunci;
            }

            if ($perlu === []) {
                continue;
            }

            $saleAda = DB::table('sales')
                ->whereIn('no_sale', $perlu)
                ->pluck('no_sale')
                ->flip()
                ->all();

            $waktu = now();
            $barisBaru = [];
            $logs = [];

            foreach ($perlu as $kunci) {
                $header = $headersByKey[$kunci];

                if (mb_strlen($kunci) > 30) {
                    $hitung['gagal']++;
                    $this->gagalPenjualan($kunci, 'Nomor penjualan melebihi 30 karakter.', $anomali, $logs);

                    continue;
                }

                if (isset($saleAda[$kunci])) {
                    $hitung['gagal']++;
                    $this->gagalPenjualan($kunci, 'Nomor penjualan sudah ada di tabel sales.', $anomali, $logs);

                    continue;
                }

                if ($header->tgl_trx === null || trim((string) $header->tgl_trx) === '') {
                    $hitung['gagal']++;
                    $this->gagalPenjualan($kunci, 'Tanggal penjualan kosong.', $anomali, $logs);

                    continue;
                }

                try {
                    $tanggal = CarbonImmutable::parse((string) $header->tgl_trx);
                } catch (\Throwable) {
                    $hitung['gagal']++;
                    $this->gagalPenjualan($kunci, 'Tanggal penjualan tidak valid.', $anomali, $logs);

                    continue;
                }

                $kunciPeriode = $tanggal->format('Y-m');
                $periode = $periodeMap[$kunciPeriode] ?? null;

                if ($periode === null) {
                    $hitung['gagal']++;
                    $this->gagalPenjualan($kunci, "Periode {$kunciPeriode} belum tersedia.", $anomali, $logs);

                    continue;
                }

                if ($periode->status !== PeriodeStatus::BUKA) {
                    $hitung['gagal']++;
                    $this->gagalPenjualan($kunci, "Periode {$kunciPeriode} sudah TUTUP.", $anomali, $logs);

                    continue;
                }

                $ppn = $this->desimal($header->ppn, 2);
                $total = $this->desimal($header->grand_total, 2);

                if (bccomp($ppn, '0', 2) === -1 || bccomp($total, '0', 2) === -1) {
                    $hitung['gagal']++;
                    $this->gagalPenjualan($kunci, 'Nilai PPN atau grand total negatif.', $anomali, $logs);

                    continue;
                }

                if (bccomp($ppn, $total, 2) === 1) {
                    $hitung['gagal']++;
                    $this->gagalPenjualan($kunci, 'PPN melebihi grand total.', $anomali, $logs);

                    continue;
                }

                [$metode, $tanpaBank] = $this->metodeBayar($this->teks($header->kd_bank));
                $subtotal = bcsub($total, $ppn, 2);
                $hitung['metode_bayar'][$metode->value]++;

                if ($tanpaBank) {
                    $hitung['tanpa_metode']++;
                    $this->tambahAnomali($anomali, 'penjualan_tanpa_metode_bayar', ['kd_penjualan' => $kunci]);
                }

                if (bccomp($total, '0', 2) === 0) {
                    $hitung['total_nol']++;
                    $this->tambahAnomali($anomali, 'penjualan_total_nol', ['kd_penjualan' => $kunci]);
                }

                $barisBaru[] = [
                    'no_sale' => $kunci,
                    'tgl' => $tanggal->toDateString(),
                    'id_user' => $pengguna->id_user,
                    'subtotal' => $subtotal,
                    'pb1' => $ppn,
                    'total' => $total,
                    'metode_bayar' => $metode->value,
                    'status' => StatusSale::SELESAI->value,
                ];
            }

            if ($barisBaru !== []) {
                DB::transaction(function () use ($barisBaru, $waktu) {
                    $mapRows = [];

                    foreach ($barisBaru as $data) {
                        $data['created_at'] = $waktu;
                        $data['updated_at'] = $waktu;
                        $idSale = (int) DB::table('sales')->insertGetId($data);
                        $mapRows[] = $this->barisPeta(
                            'trx_penjualan_h',
                            (string) $data['no_sale'],
                            'sales',
                            $idSale,
                            $waktu,
                        );
                    }

                    DB::table('legacy_id_maps')->insert($mapRows);
                });
            }

            $hitung['baru'] += count($barisBaru);
            $this->catatLogs($logs);
        }

        if ($hitung['tanpa_metode'] > 0) {
            Log::info('Penjualan legacy tanpa kd_bank memakai metode bayar default.', [
                'jumlah' => $hitung['tanpa_metode'],
                'metode' => (string) config('legacy.penjualan_metode_bayar.kosong', 'TUNAI'),
            ]);
        }

        return $hitung;
    }

    /**
     * @param  array<string, array{jumlah: int, contoh: array<int, mixed>}>  $anomali
     * @param  array<int, array{level: string, message: string, context: array<string, mixed>}>  $logs
     */
    private function gagalPenjualan(string $kdPenjualan, string $alasan, array &$anomali, array &$logs): void
    {
        $this->tambahAnomali($anomali, 'penjualan_gagal', ['kd_penjualan' => $kdPenjualan, 'alasan' => $alasan]);
        $logs[] = [
            'level' => 'warning',
            'message' => 'Penjualan legacy gagal diimpor.',
            'context' => ['kd_penjualan' => $kdPenjualan, 'alasan' => $alasan],
        ];
    }

    /**
     * @return array{0: MetodeBayar, 1: bool} [metode, tanpa kd_bank]
     */
    private function metodeBayar(?string $kdBank): array
    {
        $konfigurasi = (array) config('legacy.penjualan_metode_bayar', []);

        if ($kdBank === null) {
            $nilai = (string) ($konfigurasi['kosong'] ?? MetodeBayar::TUNAI->value);
            $tanpaBank = true;
        } else {
            $tanpaBank = false;
            $atas = strtoupper($kdBank);
            $tunai = false;

            foreach ((array) ($konfigurasi['tunai_contains'] ?? ['CASH', 'TUNAI']) as $kata) {
                if (str_contains($atas, strtoupper((string) $kata))) {
                    $tunai = true;
                    break;
                }
            }

            $qris = false;

            foreach ((array) ($konfigurasi['qris_prefix'] ?? ['QR']) as $prefix) {
                if (str_starts_with($atas, strtoupper((string) $prefix))) {
                    $qris = true;
                    break;
                }
            }

            if ($tunai) {
                $nilai = MetodeBayar::TUNAI->value;
            } elseif ($qris) {
                $nilai = MetodeBayar::QRIS->value;
            } else {
                $nilai = (string) ($konfigurasi['default'] ?? MetodeBayar::KARTU->value);
            }
        }

        $metode = MetodeBayar::tryFrom($nilai);

        if ($metode === null) {
            throw new RuntimeException("Konfigurasi metode bayar legacy tidak valid: {$nilai}");
        }

        return [$metode, $tanpaBank];
    }

    /**
     * @param  array<string, array{jumlah: int, contoh: array<int, mixed>}>  $anomali
     * @return array<string, mixed>
     */
    private function imporSaldoAwalStok(User $pengguna, array &$anomali): array
    {
        $hasil = [
            'status' => 'tidak_ada_data',
            'opname' => null,
            'purchase_orders' => 0,
            'goods_receipts' => 0,
            'batches' => 0,
            'stock_movements' => 0,
            'gagal' => 0,
        ];

        $opname = DB::table('trx_opname_h')
            ->whereNotNull('tgl_trx')
            ->orderByDesc('tgl_trx')
            ->orderByDesc('kd_opname')
            ->first();

        if ($opname === null) {
            Log::warning('Impor saldo awal stok dilewati: data opname legacy tidak tersedia.');

            return $hasil;
        }

        $kdOpname = $this->teks($opname->kd_opname);

        if ($kdOpname === null) {
            $hasil['status'] = 'gagal';
            $hasil['gagal'] = 1;
            $this->tambahAnomali($anomali, 'saldo_awal_gagal', ['alasan' => 'Kode opname terakhir kosong.']);
            Log::warning('Impor saldo awal stok gagal: kode opname terakhir kosong.');

            return $hasil;
        }

        $hasil['opname'] = $kdOpname;
        $petaOpname = LegacyIdMap::query()
            ->where('legacy_table', 'trx_opname_h')
            ->where('legacy_key', $kdOpname)
            ->first();

        if ($petaOpname !== null) {
            $hasil['status'] = 'sudah_ada';

            return $hasil;
        }

        try {
            $tanggal = CarbonImmutable::parse((string) $opname->tgl_trx);
        } catch (\Throwable) {
            $hasil['status'] = 'gagal';
            $hasil['gagal'] = 1;
            $this->tambahAnomali($anomali, 'saldo_awal_gagal', ['alasan' => 'Tanggal opname terakhir tidak valid.']);
            Log::warning('Impor saldo awal stok gagal: tanggal opname terakhir tidak valid.');

            return $hasil;
        }

        $periode = Period::query()
            ->where('bulan', $tanggal->month)
            ->where('tahun', $tanggal->year)
            ->first();

        if ($periode === null || $periode->status !== PeriodeStatus::BUKA) {
            $hasil['status'] = 'ditunda';
            $hasil['gagal'] = 1;
            $this->tambahAnomali($anomali, 'saldo_awal_gagal', [
                'alasan' => 'Periode opname terakhir tidak tersedia atau sudah TUTUP.',
            ]);
            Log::warning('Impor saldo awal stok ditunda: periode opname terakhir tidak BUKA.');

            return $hasil;
        }

        $hariKedaluwarsa = (int) config('legacy.saldo_awal_kedaluwarsa_hari', 30);

        if ($hariKedaluwarsa < 1) {
            throw new RuntimeException('Konfigurasi legacy.saldo_awal_kedaluwarsa_hari minimal 1 hari.');
        }

        $tglTerima = $tanggal->toDateString();
        $tglKedaluwarsa = CarbonImmutable::now()->startOfDay()->addDays($hariKedaluwarsa)->toDateString();
        $supplierNama = trim((string) config('legacy.saldo_awal_supplier_nama', 'Saldo Awal Legacy'));

        if ($supplierNama === '') {
            throw new RuntimeException('Konfigurasi legacy.saldo_awal_supplier_nama tidak boleh kosong.');
        }

        $suhuTerima = $this->desimal(config('legacy.saldo_awal_suhu_terima', '0.00'), 2);
        $refTipe = mb_substr((string) config('legacy.saldo_awal_ref_tipe', 'SALDO_AWAL'), 0, 30);
        $gudangMap = LegacyIdMap::query()
            ->where('legacy_table', 'ms_gudang')
            ->pluck('new_id', 'legacy_key')
            ->all();
        $barangMap = LegacyIdMap::query()
            ->where('legacy_table', 'ms_barang')
            ->pluck('new_id', 'legacy_key')
            ->all();
        $details = DB::table('trx_opname_det')
            ->where('kd_opname', $kdOpname)
            ->orderBy('no_urut')
            ->get();
        $logs = [];

        $hasil = DB::transaction(function () use (
            $details,
            $kdOpname,
            $tglTerima,
            $tglKedaluwarsa,
            $supplierNama,
            $suhuTerima,
            $refTipe,
            $gudangMap,
            $barangMap,
            $pengguna,
            &$anomali,
            &$logs,
        ) {
            $waktu = now();
            $supplier = DB::table('suppliers')
                ->where('nama', $supplierNama)
                ->whereNull('deleted_at')
                ->first(['id_supplier']);
            $idSupplier = $supplier !== null
                ? (int) $supplier->id_supplier
                : (int) DB::table('suppliers')->insertGetId([
                    'nama' => $supplierNama,
                    'kontak' => 'Impor saldo awal legacy',
                    'alamat' => null,
                    'termin_hari' => 0,
                    'created_at' => $waktu,
                    'updated_at' => $waktu,
                ]);

            $perGudang = [];
            $terpakai = [];
            $itemCache = [];
            $gagal = 0;

            foreach ($details as $detail) {
                $kdGudang = $this->teks($detail->kd_gudang);
                $kdBarang = $this->teks($detail->kd_brg);
                // Di legacy, kolom qty_sisa opname menyimpan nilai persediaan (rupiah),
                // bukan kuantitas fisik.
                $nilai = $this->desimal($detail->qty_sisa, 2);

                if (bccomp($nilai, '0', 2) === 0) {
                    continue;
                }

                if (bccomp($nilai, '0', 2) === -1) {
                    $gagal++;
                    $this->tambahAnomali($anomali, 'saldo_awal_gagal', [
                        'kd_brg' => $kdBarang,
                        'kd_gudang' => $kdGudang,
                        'alasan' => 'Nilai sisa negatif.',
                    ]);
                    $logs[] = [
                        'level' => 'warning',
                        'message' => 'Baris saldo awal dilewati karena nilai sisa negatif.',
                        'context' => ['kd_opname' => $kdOpname, 'kd_brg' => $kdBarang, 'kd_gudang' => $kdGudang],
                    ];

                    continue;
                }

                if ($kdGudang === null || $kdBarang === null) {
                    $gagal++;
                    $this->tambahAnomali($anomali, 'saldo_awal_gagal', [
                        'alasan' => 'Kode gudang atau barang kosong.',
                    ]);
                    $logs[] = [
                        'level' => 'warning',
                        'message' => 'Baris saldo awal dilewati karena kode kosong.',
                        'context' => ['kd_opname' => $kdOpname, 'kd_brg' => $kdBarang, 'kd_gudang' => $kdGudang],
                    ];

                    continue;
                }

                $kunciBaris = $kdGudang.'|'.$kdBarang;

                if (isset($terpakai[$kunciBaris])) {
                    $gagal++;
                    $this->tambahAnomali($anomali, 'saldo_awal_gagal', [
                        'kd_brg' => $kdBarang,
                        'kd_gudang' => $kdGudang,
                        'alasan' => 'Item duplikat di gudang yang sama.',
                    ]);
                    $logs[] = [
                        'level' => 'warning',
                        'message' => 'Baris saldo awal duplikat dilewati.',
                        'context' => ['kd_opname' => $kdOpname, 'kd_brg' => $kdBarang, 'kd_gudang' => $kdGudang],
                    ];

                    continue;
                }

                $terpakai[$kunciBaris] = true;
                $idWarehouse = (int) ($gudangMap[$kdGudang] ?? 0);
                $idItem = (int) ($barangMap[$kdBarang] ?? 0);

                if ($idWarehouse <= 0 || $idItem <= 0) {
                    $gagal++;
                    $this->tambahAnomali($anomali, 'saldo_awal_gagal', [
                        'kd_brg' => $kdBarang,
                        'kd_gudang' => $kdGudang,
                        'alasan' => 'Gudang atau item legacy belum dipetakan.',
                    ]);
                    $logs[] = [
                        'level' => 'warning',
                        'message' => 'Baris saldo awal dilewati karena pemetaan tidak ditemukan.',
                        'context' => ['kd_opname' => $kdOpname, 'kd_brg' => $kdBarang, 'kd_gudang' => $kdGudang],
                    ];

                    continue;
                }

                if (! array_key_exists($idItem, $itemCache)) {
                    $itemCache[$idItem] = Item::withTrashed()->find($idItem);
                }

                $item = $itemCache[$idItem];

                if ($item === null) {
                    $gagal++;
                    $this->tambahAnomali($anomali, 'saldo_awal_gagal', [
                        'kd_brg' => $kdBarang,
                        'alasan' => 'Item hasil pemetaan tidak ditemukan.',
                    ]);

                    continue;
                }

                $harga = $this->desimal($item->harga_beli_terakhir, 2);

                if (bccomp($harga, '0', 2) === -1) {
                    $gagal++;
                    $this->tambahAnomali($anomali, 'saldo_awal_gagal', [
                        'kd_brg' => $kdBarang,
                        'alasan' => 'Harga beli terakhir negatif.',
                    ]);

                    continue;
                }

                if (bccomp($harga, '0', 2) === 0) {
                    $hargaFallback = $this->hargaBeliTerakhirNonNol($kdBarang);

                    if ($hargaFallback !== null) {
                        $harga = $hargaFallback;
                        $qty = $this->nilaiKeQty($nilai, $harga);
                        $this->tambahAnomali($anomali, 'saldo_awal_harga_nol', [
                            'kd_brg' => $kdBarang,
                            'kd_gudang' => $kdGudang,
                            'nilai' => $nilai,
                            'harga_fallback' => $harga,
                            'qty' => $qty,
                        ]);
                    } else {
                        // Tanpa riwayat harga sama sekali, nilai opname dianggap satu unit
                        // dengan harga satuan sebesar nilai tersebut.
                        $harga = $nilai;
                        $qty = '1.000';
                        $this->tambahAnomali($anomali, 'saldo_awal_harga_tidak_diketahui', [
                            'kd_brg' => $kdBarang,
                            'kd_gudang' => $kdGudang,
                            'nilai' => $nilai,
                            'qty_diasumsikan' => $qty,
                        ]);
                    }
                } else {
                    $qty = $this->nilaiKeQty($nilai, $harga);
                }

                if (bccomp($qty, '0', 3) !== 1) {
                    $gagal++;
                    $this->tambahAnomali($anomali, 'saldo_awal_gagal', [
                        'kd_brg' => $kdBarang,
                        'kd_gudang' => $kdGudang,
                        'alasan' => 'Nilai sisa terlalu kecil untuk dikonversi menjadi qty.',
                    ]);

                    continue;
                }

                $perGudang[$kdGudang] ??= [
                    'id_warehouse' => $idWarehouse,
                    'items' => [],
                ];
                $perGudang[$kdGudang]['items'][] = [
                    'id_item' => $idItem,
                    'kode' => (string) $item->kode,
                    'qty' => $qty,
                    'harga' => $harga,
                    'subtotal' => Uang::kali($qty, $harga),
                ];
            }

            $jumlahPo = 0;
            $jumlahGr = 0;
            $jumlahBatch = 0;
            $balanceRows = [];
            $movementRows = [];
            $noFaktur = mb_substr('SALDO AWAL '.$kdOpname, 0, 80);

            foreach ($perGudang as $kdGudang => $gudang) {
                $totalPo = '0.00';
                $poItemRows = [];

                foreach ($gudang['items'] as $baris) {
                    $totalPo = bcadd($totalPo, $baris['subtotal'], 2);
                    $poItemRows[] = [
                        'id_po' => null,
                        'id_item' => $baris['id_item'],
                        'qty' => $baris['qty'],
                        'harga' => $baris['harga'],
                        'subtotal' => $baris['subtotal'],
                        'created_at' => $waktu,
                        'updated_at' => $waktu,
                    ];
                }

                $idPo = (int) DB::table('purchase_orders')->insertGetId([
                    'no_po' => mb_substr('SA-PO-'.$kdGudang, 0, 30),
                    'id_supplier' => $idSupplier,
                    'id_user' => $pengguna->id_user,
                    'tgl_po' => $tglTerima,
                    'tgl_dibutuhkan' => $tglTerima,
                    'status' => StatusPo::SELESAI->value,
                    'total' => $totalPo,
                    'created_at' => $waktu,
                    'updated_at' => $waktu,
                ]);
                $jumlahPo++;

                foreach ($poItemRows as &$poItem) {
                    $poItem['id_po'] = $idPo;
                }
                unset($poItem);

                DB::table('po_items')->insert($poItemRows);

                $idGr = (int) DB::table('goods_receipts')->insertGetId([
                    'no_gr' => mb_substr('SA-GR-'.$kdGudang, 0, 30),
                    'id_po' => $idPo,
                    'id_warehouse' => $gudang['id_warehouse'],
                    'id_user' => $pengguna->id_user,
                    'tgl_terima' => $tglTerima,
                    'no_faktur_supplier' => $noFaktur,
                    'suhu_terima' => $suhuTerima,
                    'status_bayar' => StatusBayar::LUNAS->value,
                    'created_at' => $waktu,
                    'updated_at' => $waktu,
                ]);
                $jumlahGr++;

                foreach ($gudang['items'] as $baris) {
                    $idGrItem = (int) DB::table('gr_items')->insertGetId([
                        'id_gr' => $idGr,
                        'id_item' => $baris['id_item'],
                        'qty_diterima' => $baris['qty'],
                        'qty_ditolak' => '0.000',
                        'harga_satuan' => $baris['harga'],
                        'alasan_tolak' => null,
                        'created_at' => $waktu,
                        'updated_at' => $waktu,
                    ]);
                    $idBatch = (int) DB::table('batches')->insertGetId([
                        'id_item' => $baris['id_item'],
                        'id_gr_item' => $idGrItem,
                        'no_batch' => mb_substr('SA-'.$kdGudang.'-'.$baris['kode'], 0, 80),
                        'tgl_terima' => $tglTerima,
                        'tgl_kedaluwarsa' => $tglKedaluwarsa,
                        'qty_awal' => $baris['qty'],
                        'harga_satuan' => $baris['harga'],
                        'created_at' => $waktu,
                        'updated_at' => $waktu,
                    ]);
                    $jumlahBatch++;
                    $balanceRows[] = [
                        'id_warehouse' => $gudang['id_warehouse'],
                        'id_batch' => $idBatch,
                        'qty' => $baris['qty'],
                        'created_at' => $waktu,
                        'updated_at' => $waktu,
                    ];
                    $movementRows[] = [
                        'tgl' => $tglTerima,
                        'id_item' => $baris['id_item'],
                        'id_batch' => $idBatch,
                        'id_warehouse' => $gudang['id_warehouse'],
                        'tipe_mutasi' => TipeMutasi::GR->value,
                        'qty' => $baris['qty'],
                        'nilai' => $baris['subtotal'],
                        'ref_tipe' => $refTipe,
                        'ref_id' => $idGr,
                        'created_at' => $waktu,
                        'updated_at' => $waktu,
                    ];
                }
            }

            if ($balanceRows !== []) {
                DB::table('stock_balances')->insert($balanceRows);
            }

            if ($movementRows !== []) {
                // Mutasi saldo awal hanya untuk kartu stok; jurnalnya sudah ada di jurnal legacy yang diimpor.
                DB::table('stock_movements')->insert($movementRows);
            }

            DB::table('legacy_id_maps')->insert($this->barisPeta(
                'trx_opname_h',
                $kdOpname,
                'opening_stock',
                0,
                $waktu,
            ));

            return [
                'status' => 'baru',
                'opname' => $kdOpname,
                'purchase_orders' => $jumlahPo,
                'goods_receipts' => $jumlahGr,
                'batches' => $jumlahBatch,
                'stock_movements' => count($movementRows),
                'gagal' => $gagal,
            ];
        });

        $this->catatLogs($logs);

        if ($hasil['batches'] > 0) {
            Log::info('Saldo awal stok legacy dibuat dari opname terakhir.', [
                'kd_opname' => $kdOpname,
                'batches' => $hasil['batches'],
                'kedaluwarsa' => $tglKedaluwarsa,
            ]);
        }

        return $hasil;
    }

    private function hargaBeliTerakhirNonNol(string $kdBarang): ?string
    {
        $nilai = DB::table('trx_pembelian_det as d')
            ->join('trx_pembelian_h as h', 'h.kd_pembelian', '=', 'd.kd_pembelian')
            ->where('d.kd_brg', $kdBarang)
            ->where('d.harga_beli', '>', 0)
            ->orderByDesc('h.tgl_trx')
            ->orderByDesc('h.kd_pembelian')
            ->orderByDesc('d.no_urut')
            ->value('d.harga_beli');

        return $nilai !== null ? $this->desimal($nilai, 2) : null;
    }

    /**
     * Konversi nilai persediaan legacy menjadi kuantitas berdasarkan harga satuan.
     */
    private function nilaiKeQty(string $nilai, string $harga): string
    {
        return bcadd(bcdiv($nilai, $harga, 6), '0.0005', 3);
    }

    /**
     * @return array<string, Period>
     */
    private function petaPeriode(): array
    {
        return Period::query()
            ->get()
            ->keyBy(fn (Period $periode) => sprintf('%04d-%02d', $periode->tahun, $periode->bulan))
            ->all();
    }

    /**
     * @param  array<string, array{jumlah: int, contoh: array<int, mixed>}>  $anomali
     * @param  array<string, mixed>  $contoh
     */
    private function tambahAnomali(array &$anomali, string $kode, array $contoh, int $jumlah = 1): void
    {
        if (! isset($anomali[$kode])) {
            $anomali[$kode] = ['jumlah' => 0, 'contoh' => []];
        }

        $anomali[$kode]['jumlah'] += $jumlah;

        if (count($anomali[$kode]['contoh']) < 5) {
            $anomali[$kode]['contoh'][] = $contoh;
        }
    }

    /**
     * @return array{legacy_table: string, legacy_key: string, new_table: string, new_id: int, created_at: mixed, updated_at: mixed}
     */
    private function barisPeta(string $tabelLegacy, string $kunci, string $tabelBaru, int $idBaru, mixed $waktu): array
    {
        return [
            'legacy_table' => $tabelLegacy,
            'legacy_key' => $kunci,
            'new_table' => $tabelBaru,
            'new_id' => $idBaru,
            'created_at' => $waktu,
            'updated_at' => $waktu,
        ];
    }

    /**
     * @param  array<int, array{level: string, message: string, context: array<string, mixed>}>  $logs
     */
    private function catatLogs(array $logs): void
    {
        foreach ($logs as $log) {
            if ($log['level'] === 'warning') {
                Log::warning($log['message'], $log['context']);
            } else {
                Log::info($log['message'], $log['context']);
            }
        }
    }

    private function teks(mixed $nilai): ?string
    {
        if ($nilai === null) {
            return null;
        }

        $hasil = trim((string) $nilai);

        return $hasil === '' ? null : $hasil;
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
