<?php

use App\Enums\AkunTipe;
use App\Enums\Peran;
use App\Enums\PeriodeStatus;
use App\Enums\SaldoNormal;
use App\Livewire\Akuntansi\AccountPeriodManager;
use App\Models\Account;
use App\Models\AuditLog;
use App\Models\Journal;
use App\Models\JournalMapping;
use App\Models\Period;
use App\Services\AccountingService;
use App\Services\ReportService;
use Database\Seeders\CoaSeeder;
use Database\Seeders\JournalMappingSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Livewire\Livewire;

it('mengisi 14 akun COA dan pemetaan untuk semua peristiwa jurnal', function () {
    $this->seed(CoaSeeder::class);
    $this->seed(JournalMappingSeeder::class);

    expect(Account::query()->count())->toBe(14);
    expect(Account::query()->where('kode', '1-1100')->value('nama'))->toBe('Kas');
    expect(Account::query()->where('kode', '5-3000')->firstOrFail()->saldo_normal)->toBe(SaldoNormal::DEBIT);

    $events = JournalMapping::query()->pluck('event')->unique()->all();
    foreach ([
        'penerimaan_barang', 'pembayaran_supplier', 'penjualan', 'hpp_penjualan',
        'waste_trimming', 'opname_kurang', 'opname_lebih', 'transfer_persediaan', 'koreksi',
        'tutup_periode_pendapatan:4-1000', 'tutup_periode_beban:5-1000',
        'buka_periode_pendapatan:4-1000', 'buka_periode_beban:5-1000',
    ] as $event) {
        expect($events)->toContain($event);
    }

    $penjualan = JournalMapping::query()->where('event', 'penjualan')->with(['akunDebit', 'akunKredit'])->get();
    expect($penjualan)->toHaveCount(2);
    expect($penjualan->pluck('akunDebit.kode')->unique()->all())->toBe(['1-1100']);
    expect($penjualan->pluck('akunKredit.kode')->sort()->values()->all())->toBe(['2-1200', '4-1000']);
});

it('memungkinkan Manajer Accounting menambah akun dan menolak kode duplikat', function () {
    $this->seed(CoaSeeder::class);
    $manajer = buatPengguna(Peran::MANAJER_AKUNTANSI);

    Livewire::actingAs($manajer)
        ->test(AccountPeriodManager::class)
        ->call('bukaFormAkun')
        ->set('kode', '6-1000')
        ->set('nama', 'Beban Listrik')
        ->set('tipe', AkunTipe::BEBAN->value)
        ->set('saldo_normal', SaldoNormal::DEBIT->value)
        ->call('simpanAkun')
        ->assertHasNoErrors();

    $this->assertDatabaseHas('accounts', ['kode' => '6-1000', 'nama' => 'Beban Listrik']);

    Livewire::actingAs($manajer)
        ->test(AccountPeriodManager::class)
        ->call('bukaFormAkun')
        ->set('kode', '6-1000')
        ->set('nama', 'Duplikat')
        ->set('tipe', AkunTipe::BEBAN->value)
        ->set('saldo_normal', SaldoNormal::DEBIT->value)
        ->call('simpanAkun')
        ->assertHasErrors('kode');
});

it('menolak menghapus akun yang masih dipakai aturan jurnal', function () {
    $this->seed(CoaSeeder::class);
    $this->seed(JournalMappingSeeder::class);
    $manajer = buatPengguna(Peran::MANAJER_AKUNTANSI);
    $kas = Account::query()->where('kode', '1-1100')->firstOrFail();

    Livewire::actingAs($manajer)
        ->test(AccountPeriodManager::class)
        ->call('hapusAkun', $kas->id_akun)
        ->assertHasErrors('akun');

    expect(Account::query()->find($kas->id_akun))->not->toBeNull();
});

it('membuat periode unik dan mengubah status buka tutup', function () {
    $manajer = buatPengguna(Peran::MANAJER_AKUNTANSI);

    Livewire::actingAs($manajer)
        ->test(AccountPeriodManager::class)
        ->set('bulan', '12')
        ->set('tahun', '2026')
        ->call('buatPeriode')
        ->assertHasNoErrors();

    $period = Period::query()->where('bulan', 12)->where('tahun', 2026)->firstOrFail();
    expect($period->status)->toBe(PeriodeStatus::BUKA);

    Livewire::actingAs($manajer)
        ->test(AccountPeriodManager::class)
        ->set('bulan', '12')
        ->set('tahun', '2026')
        ->call('buatPeriode')
        ->assertHasErrors('bulan');

    Livewire::actingAs($manajer)
        ->test(AccountPeriodManager::class)
        ->call('tutupPeriode', $period->id_periode);

    expect($period->fresh()->status)->toBe(PeriodeStatus::TUTUP);

    Livewire::actingAs($manajer)
        ->test(AccountPeriodManager::class)
        ->call('bukaDialogBuka', $period->id_periode)
        ->set('alasanBuka', 'Koreksi laporan periode uji')
        ->call('bukaKembaliPeriode', $period->id_periode)
        ->assertHasNoErrors();

    expect($period->fresh()->status)->toBe(PeriodeStatus::BUKA);
    expect(AuditLog::query()
        ->where('tabel', 'periods')
        ->get()
        ->contains(fn (AuditLog $log) => ($log->nilai_baru['alasan'] ?? null) === 'Koreksi laporan periode uji'))->toBeTrue();
});

it('menolak Finance mengubah akun atau periode', function () {
    $finance = buatPengguna(Peran::FINANCE);

    Livewire::actingAs($finance)
        ->test(AccountPeriodManager::class)
        ->call('buatPeriode')
        ->assertForbidden();
});

it('menampilkan dialog dampak tutup periode sebelum menutup periode', function () {
    $manajer = buatPengguna(Peran::MANAJER_AKUNTANSI);
    $finance = buatPengguna(Peran::FINANCE);
    $service = app(AccountingService::class);
    $kas = Account::query()->where('kode', '1-1100')->firstOrFail();
    $pendapatan = Account::query()->where('kode', '4-1000')->firstOrFail();

    $service->catatJurnalManual([
        'tgl' => '2026-12-22',
        'keterangan' => 'Penyesuaian kas',
        'lines' => [
            ['id_akun' => $kas->id_akun, 'debit' => '250000', 'kredit' => '0'],
            ['id_akun' => $pendapatan->id_akun, 'debit' => '0', 'kredit' => '250000'],
        ],
    ], $finance);

    $period = Period::query()->where('bulan', 12)->where('tahun', 2026)->firstOrFail();

    Livewire::actingAs($finance)
        ->test(AccountPeriodManager::class)
        ->call('bukaDialogTutup', $period->id_periode)
        ->assertForbidden();

    Livewire::actingAs($manajer)
        ->test(AccountPeriodManager::class)
        ->call('bukaDialogTutup', $period->id_periode)
        ->assertSet('dialogTutupId', $period->id_periode)
        ->assertSee('Dampak Tutup Periode')
        ->assertSee('Rp250.000')
        ->call('tutupPeriode', $period->id_periode)
        ->assertHasNoErrors();

    expect($period->fresh()->status)->toBe(PeriodeStatus::TUTUP);

    Livewire::actingAs($manajer)
        ->test(AccountPeriodManager::class)
        ->call('bukaDialogBuka', $period->id_periode)
        ->assertSet('dialogBukaId', $period->id_periode)
        ->assertSee('Buka Kembali Periode')
        ->assertSee('Rp500.000')
        ->call('bukaKembaliPeriode', $period->id_periode)
        ->assertHasErrors('alasanBuka')
        ->set('alasanBuka', 'Koreksi periode setelah verifikasi')
        ->call('bukaKembaliPeriode', $period->id_periode)
        ->assertHasNoErrors();

    expect($period->fresh()->status)->toBe(PeriodeStatus::BUKA);
});

it('membuat jurnal penutup seimbang saat tutup dan jurnal balik saat buka kembali', function () {
    $manajer = buatPengguna(Peran::MANAJER_AKUNTANSI);
    $service = app(AccountingService::class);
    $period = $service->buatPeriode(12, 2026);
    $kas = Account::query()->where('kode', '1-1100')->firstOrFail();
    $pendapatan = Account::query()->where('kode', '4-1000')->firstOrFail();
    $pb1 = Account::query()->where('kode', '2-1200')->firstOrFail();
    $beban = Account::query()->where('kode', '5-1000')->firstOrFail();

    $service->catatJurnalManual([
        'tgl' => '2026-12-10',
        'keterangan' => 'Penjualan uji penutup',
        'lines' => [
            ['id_akun' => $kas->id_akun, 'debit' => '1100000', 'kredit' => '0'],
            ['id_akun' => $pendapatan->id_akun, 'debit' => '0', 'kredit' => '1000000'],
            ['id_akun' => $pb1->id_akun, 'debit' => '0', 'kredit' => '100000'],
        ],
    ], $manajer);
    $service->catatJurnalManual([
        'tgl' => '2026-12-11',
        'keterangan' => 'Beban uji penutup',
        'lines' => [
            ['id_akun' => $beban->id_akun, 'debit' => '400000', 'kredit' => '0'],
            ['id_akun' => $kas->id_akun, 'debit' => '0', 'kredit' => '400000'],
        ],
    ], $manajer);

    Livewire::actingAs($manajer)
        ->test(AccountPeriodManager::class)
        ->call('tutupPeriode', $period->id_periode)
        ->assertHasNoErrors();

    expect($period->fresh()->status)->toBe(PeriodeStatus::TUTUP);

    $penutup = Journal::query()
        ->where('ref_tipe', AccountingService::REF_TUTUP_PERIODE)
        ->where('ref_id', $period->id_periode)
        ->with('lines.akun')
        ->sole();

    expect(bccomp($penutup->totalDebit(), $penutup->totalKredit(), 2))->toBe(0);
    expect($penutup->totalDebit())->toBe('1000000.00');
    expect($penutup->lines->firstWhere('akun.kode', '4-1000')->debit)->toBe('1000000.00');
    expect($penutup->lines->firstWhere('akun.kode', '5-1000')->kredit)->toBe('400000.00');
    expect($penutup->lines->firstWhere('akun.kode', '3-2000')->kredit)->toBe('600000.00');

    $laporanLabaRugi = app(ReportService::class)->labaRugi($period->fresh());
    expect($laporanLabaRugi['total_pendapatan'])->toBe('1000000.00');
    expect($laporanLabaRugi['total_beban'])->toBe('400000.00');
    expect($laporanLabaRugi['laba'])->toBe('600000.00');

    $neracaTutup = app(ReportService::class)->neraca($period->fresh());
    expect($neracaTutup['seimbang'])->toBeTrue();
    expect($neracaTutup['laba_berjalan'])->toBe('0.00');
    $labaDitahan = collect($neracaTutup['ekuitas'])->firstWhere('kode', '3-2000');
    expect($labaDitahan['saldo'])->toBe('600000.00');

    Livewire::actingAs($manajer)
        ->test(AccountPeriodManager::class)
        ->call('bukaDialogBuka', $period->id_periode)
        ->set('alasanBuka', 'Koreksi laporan setelah jurnal penutup')
        ->call('bukaKembaliPeriode', $period->id_periode)
        ->assertHasNoErrors();

    expect($period->fresh()->status)->toBe(PeriodeStatus::BUKA);

    $balik = Journal::query()
        ->where('ref_tipe', AccountingService::REF_BALIK_TUTUP_PERIODE)
        ->where('ref_id', $penutup->id_jurnal)
        ->with('lines.akun')
        ->sole();

    expect(bccomp($balik->totalDebit(), $balik->totalKredit(), 2))->toBe(0);
    expect($balik->totalDebit())->toBe('1000000.00');
    expect($balik->lines->firstWhere('akun.kode', '3-2000')->debit)->toBe('600000.00');
    expect($balik->lines->firstWhere('akun.kode', '4-1000')->kredit)->toBe('1000000.00');
    expect($balik->lines->firstWhere('akun.kode', '5-1000')->debit)->toBe('400000.00');

    $laporanLabaRugiBuka = app(ReportService::class)->labaRugi($period->fresh());
    expect($laporanLabaRugiBuka['total_pendapatan'])->toBe('1000000.00');
    expect($laporanLabaRugiBuka['laba'])->toBe('600000.00');

    $neracaBuka = app(ReportService::class)->neraca($period->fresh());
    expect($neracaBuka['seimbang'])->toBeTrue();
    expect($neracaBuka['laba_berjalan'])->toBe('600000.00');
    expect(collect($neracaBuka['ekuitas'])->firstWhere('kode', '3-2000'))->toBeNull();
});

it('mendebit Laba Ditahan saat periode ditutup dalam kondisi rugi', function () {
    $manajer = buatPengguna(Peran::MANAJER_AKUNTANSI);
    $service = app(AccountingService::class);
    $period = $service->buatPeriode(12, 2026);
    $kas = Account::query()->where('kode', '1-1100')->firstOrFail();
    $pendapatan = Account::query()->where('kode', '4-1100')->firstOrFail();
    $beban = Account::query()->where('kode', '5-2000')->firstOrFail();

    $service->catatJurnalManual([
        'tgl' => '2026-12-12',
        'keterangan' => 'Penjualan minuman uji rugi',
        'lines' => [
            ['id_akun' => $kas->id_akun, 'debit' => '300000', 'kredit' => '0'],
            ['id_akun' => $pendapatan->id_akun, 'debit' => '0', 'kredit' => '300000'],
        ],
    ], $manajer);
    $service->catatJurnalManual([
        'tgl' => '2026-12-13',
        'keterangan' => 'Waste uji rugi',
        'lines' => [
            ['id_akun' => $beban->id_akun, 'debit' => '500000', 'kredit' => '0'],
            ['id_akun' => $kas->id_akun, 'debit' => '0', 'kredit' => '500000'],
        ],
    ], $manajer);

    $service->ubahStatusPeriode($period, PeriodeStatus::TUTUP, null, $manajer);

    $penutup = Journal::query()
        ->where('ref_tipe', AccountingService::REF_TUTUP_PERIODE)
        ->with('lines.akun')
        ->sole();

    expect(bccomp($penutup->totalDebit(), $penutup->totalKredit(), 2))->toBe(0);
    expect($penutup->lines->firstWhere('akun.kode', '4-1100')->debit)->toBe('300000.00');
    expect($penutup->lines->firstWhere('akun.kode', '5-2000')->kredit)->toBe('500000.00');
    expect($penutup->lines->firstWhere('akun.kode', '3-2000')->debit)->toBe('200000.00');
});

it('hanya Manajer Accounting yang boleh menutup atau membuka kembali periode di service', function () {
    $manajer = buatPengguna(Peran::MANAJER_AKUNTANSI);
    $finance = buatPengguna(Peran::FINANCE);
    $service = app(AccountingService::class);
    $period = $service->buatPeriode(12, 2026);

    expect(fn () => $service->ubahStatusPeriode($period, PeriodeStatus::TUTUP, null, $finance))
        ->toThrow(AuthorizationException::class);

    $service->ubahStatusPeriode($period, PeriodeStatus::TUTUP, null, $manajer);

    expect(fn () => $service->ubahStatusPeriode($period, PeriodeStatus::BUKA, 'Koreksi laporan', $finance))
        ->toThrow(AuthorizationException::class);
    expect($period->fresh()->status)->toBe(PeriodeStatus::TUTUP);
});

it('menggulung status periode bila jurnal penutup gagal dibuat', function () {
    $manajer = buatPengguna(Peran::MANAJER_AKUNTANSI);
    $service = app(AccountingService::class);
    $period = $service->buatPeriode(12, 2026);
    $kas = Account::query()->where('kode', '1-1100')->firstOrFail();
    $pendapatan = Account::query()->where('kode', '4-1000')->firstOrFail();

    $service->catatJurnalManual([
        'tgl' => '2026-12-14',
        'keterangan' => 'Penjualan uji gagal tutup',
        'lines' => [
            ['id_akun' => $kas->id_akun, 'debit' => '500000', 'kredit' => '0'],
            ['id_akun' => $pendapatan->id_akun, 'debit' => '0', 'kredit' => '500000'],
        ],
    ], $manajer);

    JournalMapping::query()->where('event', 'tutup_periode_pendapatan:4-1000')->delete();
    $jumlahJurnal = Journal::query()->count();

    Livewire::actingAs($manajer)
        ->test(AccountPeriodManager::class)
        ->call('tutupPeriode', $period->id_periode)
        ->assertHasErrors('periode');

    expect($period->fresh()->status)->toBe(PeriodeStatus::BUKA);
    expect(Journal::query()->count())->toBe($jumlahJurnal);
});
