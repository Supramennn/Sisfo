<?php

use App\Enums\AkunTipe;
use App\Enums\Peran;
use App\Enums\PeriodeStatus;
use App\Enums\SaldoNormal;
use App\Livewire\Akuntansi\AccountPeriodManager;
use App\Models\Account;
use App\Models\AuditLog;
use App\Models\JournalMapping;
use App\Models\Period;
use App\Services\AccountingService;
use Database\Seeders\CoaSeeder;
use Database\Seeders\JournalMappingSeeder;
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
        ->assertSee('Rp250.000')
        ->call('bukaKembaliPeriode', $period->id_periode)
        ->assertHasErrors('alasanBuka')
        ->set('alasanBuka', 'Koreksi periode setelah verifikasi')
        ->call('bukaKembaliPeriode', $period->id_periode)
        ->assertHasNoErrors();

    expect($period->fresh()->status)->toBe(PeriodeStatus::BUKA);
});
