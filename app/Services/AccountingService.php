<?php

namespace App\Services;

use App\Enums\AksiAudit;
use App\Enums\AkunTipe;
use App\Enums\Peran;
use App\Enums\PeriodeStatus;
use App\Enums\StatusBayar;
use App\Enums\StatusPenerimaan;
use App\Enums\StatusSale;
use App\Enums\StatusTransfer;
use App\Enums\SumberJurnal;
use App\Events\TransaksiTerposting;
use App\Models\Account;
use App\Models\AuditLog;
use App\Models\CashbankAccount;
use App\Models\GoodsReceipt;
use App\Models\GrItem;
use App\Models\Journal;
use App\Models\JournalMapping;
use App\Models\Payment;
use App\Models\Period;
use App\Models\Sale;
use App\Models\Transfer;
use App\Models\User;
use App\Support\Desimal;
use App\Support\Format;
use App\Support\NomorDokumen;
use App\Support\Uang;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class AccountingService
{
    public const REF_TUTUP_PERIODE = 'TUTUP_PERIODE';

    public const REF_BALIK_TUTUP_PERIODE = 'BALIK_TUTUP_PERIODE';

    public function buatPeriode(int $bulan, int $tahun): Period
    {
        if ($bulan < 1 || $bulan > 12 || $tahun < 2000 || $tahun > 2100) {
            throw new InvalidArgumentException('Bulan atau tahun periode tidak valid.');
        }

        if (Period::query()->where('bulan', $bulan)->where('tahun', $tahun)->exists()) {
            throw new DomainException('Periode tersebut sudah ada.');
        }

        return DB::transaction(fn () => Period::create([
            'bulan' => $bulan,
            'tahun' => $tahun,
            'status' => PeriodeStatus::BUKA->value,
        ]));
    }

    public function ubahStatusPeriode(Period $period, PeriodeStatus $status, ?string $alasan = null, ?User $pelaku = null): Period
    {
        $pengguna = $this->pastikanManajer($pelaku ?? Auth::user());

        if ($period->status === $status) {
            return $period;
        }

        $alasan = $alasan !== null ? trim($alasan) : null;

        return DB::transaction(function () use ($period, $status, $alasan, $pengguna) {
            $data = Period::query()->lockForUpdate()->findOrFail($period->id_periode);

            if ($data->status === $status) {
                return $data;
            }

            $statusLama = $data->status;
            $menutup = $statusLama === PeriodeStatus::BUKA && $status === PeriodeStatus::TUTUP;
            $membukaKembali = $statusLama === PeriodeStatus::TUTUP && $status === PeriodeStatus::BUKA;

            if ($membukaKembali) {
                if ($alasan === null || $alasan === '') {
                    throw new DomainException('Alasan pembukaan kembali periode wajib diisi.');
                }

                if (mb_strlen($alasan) > 255) {
                    throw new InvalidArgumentException('Alasan pembukaan kembali periode maksimal 255 karakter.');
                }
            }

            if ($menutup) {
                $this->catatJurnalPenutup($data, $pengguna);
                $data->update(['status' => $status->value]);
            } elseif ($membukaKembali) {
                // Status dibuka lebih dulu agar jurnal balik dapat memakai periode ini.
                $data->update(['status' => $status->value]);
                $this->catatJurnalBalikPenutup($data, $pengguna, (string) $alasan);

                AuditLog::create([
                    'id_user' => $pengguna->id_user,
                    'tabel' => 'periods',
                    'id_record' => $data->getKey(),
                    'aksi' => AksiAudit::UPDATE->value,
                    'nilai_lama' => ['status' => $statusLama->value],
                    'nilai_baru' => ['status' => $status->value, 'alasan' => $alasan],
                    'waktu' => now(),
                ]);
            } else {
                $data->update(['status' => $status->value]);
            }

            return $data;
        });
    }

    private function catatJurnalPenutup(Period $periode, User $pengguna): ?Journal
    {
        $baris = $this->barisPenutupPeriode($periode);

        if ($baris === []) {
            return null;
        }

        [, $akhir] = $this->rentangPeriode($periode);

        return $this->catatJurnalOtomatis(new TransaksiTerposting(
            self::REF_TUTUP_PERIODE,
            (int) $periode->id_periode,
            $akhir,
            (int) $pengguna->id_user,
            sprintf('Penutupan periode %s %d', Format::bulan($periode->bulan), $periode->tahun),
            $baris,
        ));
    }

    private function catatJurnalBalikPenutup(Period $periode, User $pengguna, string $alasan): void
    {
        $penutup = Journal::query()
            ->where('ref_tipe', self::REF_TUTUP_PERIODE)
            ->where('ref_id', $periode->id_periode)
            ->whereNotExists(function ($sub) {
                $sub->select(DB::raw(1))
                    ->from('journals as balik')
                    ->where('balik.ref_tipe', self::REF_BALIK_TUTUP_PERIODE)
                    ->whereColumn('balik.ref_id', 'journals.id_jurnal');
            })
            ->with('lines')
            ->orderBy('id_jurnal')
            ->lockForUpdate()
            ->get();

        [, $akhir] = $this->rentangPeriode($periode);

        foreach ($penutup as $jurnal) {
            $baris = $this->barisBalikPenutup($jurnal);

            if ($baris === []) {
                continue;
            }

            $this->catatJurnalOtomatis(new TransaksiTerposting(
                self::REF_BALIK_TUTUP_PERIODE,
                (int) $jurnal->id_jurnal,
                $akhir,
                (int) $pengguna->id_user,
                mb_substr(sprintf(
                    'Pembukaan kembali periode %s %d: %s',
                    Format::bulan($periode->bulan),
                    $periode->tahun,
                    $alasan,
                ), 0, 255),
                $baris,
            ));
        }
    }

    /**
     * @return array<int, array{event: string, konteks: string, nominal: string}>
     */
    private function barisPenutupPeriode(Period $periode): array
    {
        [$awal, $akhir] = $this->rentangPeriode($periode);
        $rows = DB::table('journal_lines as jl')
            ->join('journals as j', 'j.id_jurnal', '=', 'jl.id_jurnal')
            ->join('accounts as a', 'a.id_akun', '=', 'jl.id_akun')
            ->whereBetween('j.tgl', [$awal, $akhir])
            ->whereIn('a.tipe', [AkunTipe::PENDAPATAN->value, AkunTipe::BEBAN->value])
            ->whereNotIn('j.ref_tipe', [self::REF_TUTUP_PERIODE, self::REF_BALIK_TUTUP_PERIODE])
            ->select(['a.kode', 'a.tipe', 'jl.debit', 'jl.kredit'])
            ->get();

        $saldo = [];
        foreach ($rows as $row) {
            $kode = (string) $row->kode;
            $tipe = (string) $row->tipe;
            $saldo[$kode] ??= ['tipe' => $tipe, 'nilai' => '0.00'];

            $delta = $tipe === AkunTipe::PENDAPATAN->value
                ? bcsub((string) $row->kredit, (string) $row->debit, 2)
                : bcsub((string) $row->debit, (string) $row->kredit, 2);

            $saldo[$kode]['nilai'] = bcadd($saldo[$kode]['nilai'], $delta, 2);
        }

        $baris = [];
        foreach ($saldo as $kode => $data) {
            $nilai = $data['nilai'];
            $banding = bccomp($nilai, '0', 2);

            if ($banding === 0) {
                continue;
            }

            $positif = $banding === 1;
            $nominal = $positif ? $nilai : bcsub('0', $nilai, 2);

            if ($data['tipe'] === AkunTipe::PENDAPATAN->value) {
                $event = $positif ? 'tutup_periode_pendapatan' : 'buka_periode_pendapatan';
            } else {
                $event = $positif ? 'tutup_periode_beban' : 'buka_periode_beban';
            }

            $baris[] = ['event' => $event, 'konteks' => $kode, 'nominal' => $nominal];
        }

        return $baris;
    }

    /**
     * @return array<int, array{event: string, konteks: string, nominal: string}>
     */
    private function barisBalikPenutup(Journal $jurnalPenutup): array
    {
        $akun = Account::query()
            ->whereIn('id_akun', $jurnalPenutup->lines->pluck('id_akun')->unique()->all())
            ->get()
            ->keyBy('id_akun');

        $baris = [];
        foreach ($jurnalPenutup->lines as $line) {
            $dataAkun = $akun->get((int) $line->id_akun);
            if (! $dataAkun) {
                throw new DomainException("Akun pada jurnal penutup {$jurnalPenutup->no_jurnal} tidak ditemukan.");
            }

            $debit = Uang::normalisasi((string) $line->debit, 2);
            $kredit = Uang::normalisasi((string) $line->kredit, 2);

            if ($dataAkun->tipe === AkunTipe::PENDAPATAN) {
                if (bccomp($debit, '0', 2) === 1) {
                    $baris[] = ['event' => 'buka_periode_pendapatan', 'konteks' => $dataAkun->kode, 'nominal' => $debit];
                } elseif (bccomp($kredit, '0', 2) === 1) {
                    $baris[] = ['event' => 'tutup_periode_pendapatan', 'konteks' => $dataAkun->kode, 'nominal' => $kredit];
                }
            } elseif ($dataAkun->tipe === AkunTipe::BEBAN) {
                if (bccomp($kredit, '0', 2) === 1) {
                    $baris[] = ['event' => 'buka_periode_beban', 'konteks' => $dataAkun->kode, 'nominal' => $kredit];
                } elseif (bccomp($debit, '0', 2) === 1) {
                    $baris[] = ['event' => 'tutup_periode_beban', 'konteks' => $dataAkun->kode, 'nominal' => $debit];
                }
            }
        }

        return $baris;
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function rentangPeriode(Period $periode): array
    {
        $awal = sprintf('%04d-%02d-01', $periode->tahun, $periode->bulan);
        $akhir = CarbonImmutable::parse($awal)->endOfMonth()->toDateString();

        return [$awal, $akhir];
    }

    private function pastikanManajer(?User $pengguna): User
    {
        if (! $pengguna instanceof User || ! $pengguna->hasRole(Peran::MANAJER_AKUNTANSI)) {
            throw new AuthorizationException('Hanya Manajer Accounting yang dapat menutup atau membuka kembali periode.');
        }

        return $pengguna;
    }

    /**
     * @return array{jumlah_jurnal: int, total_debit: string, penjualan_menunggu_stok: int, transfer_belum_selesai: int}
     */
    public function dampakTutupPeriode(Period $period): array
    {
        $awal = sprintf('%04d-%02d-01', $period->tahun, $period->bulan);
        $akhir = CarbonImmutable::parse($awal)->endOfMonth()->toDateString();

        $jumlahJurnal = Journal::query()->where('id_periode', $period->id_periode)->count();
        $debitRows = DB::table('journal_lines as jl')
            ->join('journals as j', 'j.id_jurnal', '=', 'jl.id_jurnal')
            ->where('j.id_periode', $period->id_periode)
            ->pluck('jl.debit');

        $totalDebit = '0.00';
        foreach ($debitRows as $debit) {
            $totalDebit = bcadd($totalDebit, (string) $debit, 2);
        }

        return [
            'jumlah_jurnal' => $jumlahJurnal,
            'total_debit' => $totalDebit,
            'penjualan_menunggu_stok' => Sale::query()
                ->whereBetween('tgl', [$awal, $akhir])
                ->where('status', StatusSale::MENUNGGU_STOK->value)
                ->count(),
            'transfer_belum_selesai' => Transfer::query()
                ->whereBetween('tgl', [$awal, $akhir])
                ->whereIn('status', [StatusTransfer::DRAFT->value, StatusTransfer::DIKIRIM->value])
                ->count(),
        ];
    }

    public function catatJurnalOtomatis(TransaksiTerposting $event): ?Journal
    {
        return DB::transaction(function () use ($event) {
            $tgl = $this->tanggalValid($event->tgl, 'Tanggal jurnal');

            $debitAkun = [];
            $kreditAkun = [];

            foreach ($event->baris as $baris) {
                $nominal = Desimal::normalisasi((string) ($baris['nominal'] ?? '0'), 'Nominal jurnal', 2);

                if (bccomp($nominal, '0', 2) !== 1) {
                    continue;
                }

                $namaEvent = trim((string) ($baris['event'] ?? ''));
                if ($namaEvent === '') {
                    throw new InvalidArgumentException('Peristiwa jurnal wajib diisi.');
                }

                $konteks = $baris['konteks'] ?? null;
                $konteks = $konteks !== null && trim((string) $konteks) !== '' ? trim((string) $konteks) : null;
                $mapping = $this->cariMapping($namaEvent, $konteks);

                $idDebit = (int) $mapping->id_akun_debit;
                $idKredit = (int) $mapping->id_akun_kredit;

                $debitAkun[$idDebit] = bcadd($debitAkun[$idDebit] ?? '0.00', $nominal, 2);
                $kreditAkun[$idKredit] = bcadd($kreditAkun[$idKredit] ?? '0.00', $nominal, 2);
            }

            if ($debitAkun === [] && $kreditAkun === []) {
                return null;
            }

            $lines = $this->barisNetting($debitAkun, $kreditAkun);

            if ($lines === []) {
                return null;
            }

            $totalDebit = '0.00';
            $totalKredit = '0.00';
            foreach ($lines as $line) {
                $totalDebit = bcadd($totalDebit, $line['debit'], 2);
                $totalKredit = bcadd($totalKredit, $line['kredit'], 2);
            }

            if (bccomp($totalDebit, $totalKredit, 2) !== 0) {
                throw new DomainException('Jurnal tidak seimbang: total debit harus sama dengan total kredit.');
            }

            $periode = $this->periodeUntukTanggal($tgl);
            $pengguna = $this->penggunaValid($event->idUser);

            $journal = Journal::create([
                'no_jurnal' => NomorDokumen::berikutnya('JU', 'journals', 'no_jurnal', 'tgl', $tgl->toDateString()),
                'tgl' => $tgl->toDateString(),
                'id_periode' => $periode->id_periode,
                'ref_tipe' => $event->refTipe,
                'ref_id' => $event->refId,
                'keterangan' => mb_substr($event->keterangan, 0, 255),
                'sumber' => SumberJurnal::OTOMATIS->value,
                'id_user' => $pengguna->id_user,
            ]);

            $this->tulisBaris($journal, $lines);

            return $journal->fresh(['lines.akun', 'period', 'user']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function catatJurnalManual(array $data, ?User $user = null): Journal
    {
        return DB::transaction(function () use ($data, $user) {
            $tgl = $this->tanggalValid($data['tgl'] ?? '', 'Tanggal jurnal');
            $keterangan = trim((string) ($data['keterangan'] ?? ''));

            if ($keterangan === '' || mb_strlen($keterangan) > 255) {
                throw new InvalidArgumentException('Keterangan jurnal wajib diisi, maksimal 255 karakter.');
            }

            $pengguna = $this->penggunaValid($user?->id_user ?? Auth::id());
            $inputLines = $data['lines'] ?? [];

            if (! is_array($inputLines) || count($inputLines) < 2) {
                throw new InvalidArgumentException('Jurnal manual minimal memiliki dua baris.');
            }

            $lines = [];
            $totalDebit = '0.00';
            $totalKredit = '0.00';
            $akunTerpakai = [];

            foreach ($inputLines as $line) {
                $idAkun = (int) ($line['id_akun'] ?? 0);

                if ($idAkun <= 0 || ! Account::query()->whereKey($idAkun)->exists()) {
                    throw new InvalidArgumentException('Akun jurnal tidak ditemukan.');
                }

                $debit = Desimal::normalisasi((string) ($line['debit'] ?? '0'), 'Debit', 2);
                $kredit = Desimal::normalisasi((string) ($line['kredit'] ?? '0'), 'Kredit', 2);

                $adaDebit = bccomp($debit, '0', 2) === 1;
                $adaKredit = bccomp($kredit, '0', 2) === 1;

                if ($adaDebit && $adaKredit) {
                    throw new InvalidArgumentException('Satu baris jurnal hanya boleh berisi debit atau kredit.');
                }

                if (! $adaDebit && ! $adaKredit) {
                    continue;
                }

                $lines[] = [
                    'id_akun' => $idAkun,
                    'debit' => $adaDebit ? $debit : '0.00',
                    'kredit' => $adaKredit ? $kredit : '0.00',
                ];
                $akunTerpakai[$idAkun] = true;
                $totalDebit = bcadd($totalDebit, $debit, 2);
                $totalKredit = bcadd($totalKredit, $kredit, 2);
            }

            if (count($lines) < 2) {
                throw new InvalidArgumentException('Jurnal manual minimal memiliki dua baris bermakna.');
            }

            if (bccomp($totalDebit, '0', 2) !== 1) {
                throw new InvalidArgumentException('Total jurnal harus lebih dari 0.');
            }

            if (bccomp($totalDebit, $totalKredit, 2) !== 0) {
                throw new DomainException('Jurnal tidak seimbang: total debit harus sama dengan total kredit.');
            }

            $periode = $this->periodeUntukTanggal($tgl);

            $journal = Journal::create([
                'no_jurnal' => NomorDokumen::berikutnya('JU', 'journals', 'no_jurnal', 'tgl', $tgl->toDateString()),
                'tgl' => $tgl->toDateString(),
                'id_periode' => $periode->id_periode,
                'ref_tipe' => 'MANUAL',
                'ref_id' => 0,
                'keterangan' => $keterangan,
                'sumber' => SumberJurnal::MANUAL->value,
                'id_user' => $pengguna->id_user,
            ]);

            $this->tulisBaris($journal, $lines);

            return $journal->fresh(['lines.akun', 'period', 'user']);
        });
    }

    public function balikJurnal(Journal $asal, ?User $user = null, ?string $tgl = null): Journal
    {
        return DB::transaction(function () use ($asal, $user, $tgl) {
            $asli = Journal::query()->with('lines')->lockForUpdate()->findOrFail($asal->id_jurnal);
            $pengguna = $this->penggunaValid($user?->id_user ?? Auth::id());
            $tanggal = $this->tanggalValid($tgl ?? now()->toDateString(), 'Tanggal jurnal balik');

            if (Journal::query()->where('ref_tipe', 'KOREKSI')->where('ref_id', $asli->id_jurnal)->exists()) {
                throw new DomainException("Jurnal {$asli->no_jurnal} sudah memiliki jurnal balik.");
            }

            if ($asli->lines->isEmpty()) {
                throw new DomainException('Jurnal asal tidak memiliki baris.');
            }

            $lines = [];
            $totalDebit = '0.00';
            $totalKredit = '0.00';

            foreach ($asli->lines as $line) {
                $debit = Uang::normalisasi((string) $line->kredit, 2);
                $kredit = Uang::normalisasi((string) $line->debit, 2);
                $lines[] = ['id_akun' => (int) $line->id_akun, 'debit' => $debit, 'kredit' => $kredit];
                $totalDebit = bcadd($totalDebit, $debit, 2);
                $totalKredit = bcadd($totalKredit, $kredit, 2);
            }

            if (bccomp($totalDebit, $totalKredit, 2) !== 0) {
                throw new DomainException('Jurnal balik tidak seimbang.');
            }

            $periode = $this->periodeUntukTanggal($tanggal);

            $journal = Journal::create([
                'no_jurnal' => NomorDokumen::berikutnya('JU', 'journals', 'no_jurnal', 'tgl', $tanggal->toDateString()),
                'tgl' => $tanggal->toDateString(),
                'id_periode' => $periode->id_periode,
                'ref_tipe' => 'KOREKSI',
                'ref_id' => $asli->id_jurnal,
                'keterangan' => mb_substr("Jurnal balik {$asli->no_jurnal}: {$asli->keterangan}", 0, 255),
                'sumber' => SumberJurnal::MANUAL->value,
                'id_user' => $pengguna->id_user,
            ]);

            $this->tulisBaris($journal, $lines);

            return $journal->fresh(['lines.akun', 'period', 'user']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function catatPembayaran(array $data, ?User $user = null): Payment
    {
        return DB::transaction(function () use ($data, $user) {
            $tgl = $this->tanggalValid($data['tgl'] ?? '', 'Tanggal pembayaran');
            $pengguna = $this->penggunaValid($user?->id_user ?? Auth::id());

            $gr = GoodsReceipt::query()
                ->with(['po.supplier', 'items'])
                ->lockForUpdate()
                ->find((int) ($data['id_gr'] ?? 0));

            if (! $gr) {
                throw new InvalidArgumentException('Penerimaan barang tidak ditemukan.');
            }

            if ($gr->status !== StatusPenerimaan::SELESAI) {
                throw new DomainException("Penerimaan {$gr->no_gr} belum disetujui atau ditolak. Pembayaran tidak dapat dicatat.");
            }

            $jumlah = Desimal::normalisasi((string) ($data['jumlah'] ?? '0'), 'Jumlah pembayaran', 2);
            if (bccomp($jumlah, '0', 2) !== 1) {
                throw new InvalidArgumentException('Jumlah pembayaran harus lebih dari 0.');
            }

            $kasbank = CashbankAccount::query()->find((int) ($data['id_kasbank'] ?? 0));
            if (! $kasbank) {
                throw new InvalidArgumentException('Akun kas/bank tidak ditemukan.');
            }

            $total = $this->totalPenerimaan($gr);
            $dibayar = $this->totalDibayar((int) $gr->id_gr);
            $sisa = bcsub($total, $dibayar, 2);

            if (bccomp($sisa, '0', 2) !== 1) {
                throw new DomainException("Penerimaan {$gr->no_gr} sudah lunas.");
            }

            if (bccomp($jumlah, $sisa, 2) === 1) {
                throw new DomainException('Jumlah pembayaran melebihi sisa hutang '.Format::rupiah($sisa).'.');
            }

            $this->periodeUntukTanggal($tgl);

            $payment = Payment::create([
                'id_gr' => $gr->id_gr,
                'id_kasbank' => $kasbank->id_kasbank,
                'id_user' => $pengguna->id_user,
                'tgl' => $tgl->toDateString(),
                'jumlah' => $jumlah,
            ]);

            if (bccomp(bcadd($dibayar, $jumlah, 2), $total, 2) >= 0) {
                $gr->update(['status_bayar' => StatusBayar::LUNAS->value]);
            }

            TransaksiTerposting::dispatch(
                'PAYMENT',
                $payment->id_bayar,
                $tgl->toDateString(),
                $pengguna->id_user,
                "Pembayaran hutang {$gr->no_gr}",
                [[
                    'event' => 'pembayaran_supplier',
                    'konteks' => $kasbank->tipe->value,
                    'nominal' => $jumlah,
                ]],
            );

            return $payment->fresh(['gr', 'kasbank', 'user']);
        });
    }

    /**
     * @return array<int, array{id_gr: int, no_gr: string, supplier: string, tgl_terima: string, jatuh_tempo: string, total: string, dibayar: string, sisa: string, terlambat: int, status_bayar: StatusBayar}>
     */
    public function daftarHutang(): array
    {
        $receipts = GoodsReceipt::query()
            ->with(['po.supplier'])
            ->where('status', StatusPenerimaan::SELESAI->value)
            ->orderBy('tgl_terima')
            ->orderBy('id_gr')
            ->get();

        $hariIni = CarbonImmutable::now()->startOfDay();
        $hasil = [];

        foreach ($receipts as $gr) {
            $total = $this->totalPenerimaan($gr);
            $dibayar = $this->totalDibayar((int) $gr->id_gr);
            $sisa = bcsub($total, $dibayar, 2);

            if (bccomp($sisa, '0', 2) !== 1) {
                continue;
            }

            $termin = (int) ($gr->po?->supplier?->termin_hari ?? 0);
            $jatuhTempo = CarbonImmutable::parse($gr->tgl_terima->toDateString())->addDays($termin);
            $terlambat = $jatuhTempo->lt($hariIni) ? (int) $jatuhTempo->diffInDays($hariIni) : 0;

            $hasil[] = [
                'id_gr' => (int) $gr->id_gr,
                'no_gr' => (string) $gr->no_gr,
                'supplier' => (string) ($gr->po?->supplier?->nama ?? '-'),
                'tgl_terima' => $gr->tgl_terima->toDateString(),
                'jatuh_tempo' => $jatuhTempo->toDateString(),
                'total' => $total,
                'dibayar' => $dibayar,
                'sisa' => $sisa,
                'terlambat' => $terlambat,
                'status_bayar' => $gr->status_bayar,
            ];
        }

        usort($hasil, fn (array $a, array $b) => strcmp($a['jatuh_tempo'], $b['jatuh_tempo']));

        return $hasil;
    }

    /**
     * @return array<int, array{id_kasbank: int, nama: string, tipe: string, akun_kode: string, akun_nama: string, saldo: string}>
     */
    public function saldoKasBank(): array
    {
        $accounts = CashbankAccount::query()->with('akun')->orderBy('nama')->get();
        $hasil = [];

        foreach ($accounts as $account) {
            $rows = DB::table('journal_lines')
                ->where('id_akun', $account->id_akun)
                ->select(['debit', 'kredit'])
                ->get();

            $saldo = '0.00';
            foreach ($rows as $row) {
                $saldo = bcadd($saldo, bcsub((string) $row->debit, (string) $row->kredit, 2), 2);
            }

            $hasil[] = [
                'id_kasbank' => (int) $account->id_kasbank,
                'nama' => (string) $account->nama,
                'tipe' => $account->tipe->label(),
                'akun_kode' => (string) ($account->akun?->kode ?? '-'),
                'akun_nama' => (string) ($account->akun?->nama ?? '-'),
                'saldo' => $saldo,
            ];
        }

        return $hasil;
    }

    private function totalPenerimaan(GoodsReceipt $gr): string
    {
        $items = $gr->relationLoaded('items')
            ? $gr->items
            : GrItem::query()->where('id_gr', $gr->id_gr)->get(['qty_diterima', 'harga_satuan']);

        $total = '0.00';
        foreach ($items as $item) {
            $total = bcadd($total, Uang::kali((string) $item->qty_diterima, (string) $item->harga_satuan), 2);
        }

        return $total;
    }

    private function totalDibayar(int $idGr): string
    {
        $rows = Payment::query()->where('id_gr', $idGr)->pluck('jumlah');

        $total = '0.00';
        foreach ($rows as $jumlah) {
            $total = bcadd($total, (string) $jumlah, 2);
        }

        return $total;
    }

    /**
     * @param  array<int, string>  $debitAkun
     * @param  array<int, string>  $kreditAkun
     * @return array<int, array{id_akun: int, debit: string, kredit: string}>
     */
    private function barisNetting(array $debitAkun, array $kreditAkun): array
    {
        $ids = array_unique(array_merge(array_keys($debitAkun), array_keys($kreditAkun)));
        sort($ids);
        $lines = [];

        foreach ($ids as $idAkun) {
            $debit = $debitAkun[$idAkun] ?? '0.00';
            $kredit = $kreditAkun[$idAkun] ?? '0.00';
            $selisih = bcsub($debit, $kredit, 2);

            if (bccomp($selisih, '0', 2) === 1) {
                $lines[] = ['id_akun' => (int) $idAkun, 'debit' => $selisih, 'kredit' => '0.00'];
            } elseif (bccomp($selisih, '0', 2) === -1) {
                $lines[] = ['id_akun' => (int) $idAkun, 'debit' => '0.00', 'kredit' => bcsub('0', $selisih, 2)];
            }
        }

        return $lines;
    }

    /**
     * @param  array<int, array{id_akun: int, debit: string, kredit: string}>  $lines
     */
    private function tulisBaris(Journal $journal, array $lines): void
    {
        foreach ($lines as $line) {
            $journal->lines()->create([
                'id_akun' => $line['id_akun'],
                'debit' => $line['debit'],
                'kredit' => $line['kredit'],
            ]);
        }
    }

    private function cariMapping(string $event, ?string $konteks): JournalMapping
    {
        $kunci = [];
        if ($konteks !== null) {
            $kunci[] = $event.':'.$konteks;
        }
        $kunci[] = $event;

        foreach ($kunci as $kunciEvent) {
            $rows = JournalMapping::query()
                ->where('event', $kunciEvent)
                ->with(['akunDebit', 'akunKredit'])
                ->limit(2)
                ->get();

            if ($rows->isEmpty()) {
                continue;
            }

            if ($rows->count() > 1) {
                throw new DomainException("Pemetaan jurnal {$kunciEvent} memiliki lebih dari satu baris; gunakan konteks yang lebih spesifik.");
            }

            $mapping = $rows->first();
            if (! $mapping->akunDebit || ! $mapping->akunKredit) {
                throw new DomainException("Akun pada pemetaan jurnal {$kunciEvent} tidak ditemukan.");
            }

            return $mapping;
        }

        throw new DomainException("Pemetaan jurnal untuk peristiwa {$kunci[0]} belum tersedia.");
    }

    private function periodeUntukTanggal(CarbonImmutable $tanggal): Period
    {
        $periode = Period::query()
            ->where('bulan', $tanggal->month)
            ->where('tahun', $tanggal->year)
            ->lockForUpdate()
            ->first();

        if (! $periode) {
            $periode = Period::create([
                'bulan' => $tanggal->month,
                'tahun' => $tanggal->year,
                'status' => PeriodeStatus::BUKA->value,
            ]);
        }

        if ($periode->status === PeriodeStatus::TUTUP) {
            throw new DomainException('Periode '.Format::bulan($tanggal->month).' '.$tanggal->year.' sudah ditutup. Jurnal tidak dapat dicatat.');
        }

        return $periode;
    }

    private function tanggalValid(mixed $nilai, string $label): CarbonImmutable
    {
        try {
            return CarbonImmutable::parse((string) $nilai);
        } catch (\Throwable) {
            throw new InvalidArgumentException("{$label} tidak valid.");
        }
    }

    private function penggunaValid(mixed $idUser): User
    {
        $user = User::query()->find((int) $idUser);

        if (! $user) {
            throw new InvalidArgumentException('Pengguna pencatat jurnal tidak ditemukan.');
        }

        return $user;
    }
}
