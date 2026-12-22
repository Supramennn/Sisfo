<?php

use App\Enums\Peran;
use App\Enums\StatusBayar;
use App\Enums\TipeKasBank;
use App\Livewire\Akuntansi\CashbankManager;
use App\Livewire\Akuntansi\JournalManager;
use App\Models\Account;
use App\Models\CashbankAccount;
use App\Models\GoodsReceipt;
use App\Models\GrItem;
use App\Models\Journal;
use App\Models\Payment;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Services\AccountingService;
use Livewire\Livewire;

function uiAkun(string $kode): Account
{
    return Account::query()->where('kode', $kode)->firstOrFail();
}

it('mencatat jurnal manual, memfilter daftar, dan membuat jurnal balik lewat Livewire', function () {
    $finance = buatPengguna(Peran::FINANCE);
    $kas = uiAkun('1-1100');
    $pendapatan = uiAkun('4-1000');

    Livewire::actingAs($finance)
        ->test(JournalManager::class)
        ->assertOk()
        ->assertSee('Jurnal')
        ->call('bukaFormManual')
        ->assertSet('formManualOpen', true)
        ->set('tgl', '2026-12-22')
        ->set('keterangan', 'Penyesuaian kas')
        ->set('lines.0.id_akun', (string) $kas->id_akun)
        ->set('lines.0.debit', '100000')
        ->set('lines.0.kredit', '')
        ->set('lines.1.id_akun', (string) $pendapatan->id_akun)
        ->set('lines.1.debit', '')
        ->set('lines.1.kredit', '100000')
        ->call('simpanManual')
        ->assertHasNoErrors();

    $journal = Journal::query()->firstOrFail();
    expect($journal->no_jurnal)->toBe('JU-0001');
    expect($journal->sumber->value)->toBe('MANUAL');

    Livewire::actingAs($finance)
        ->test(JournalManager::class)
        ->call('bukaDetail', $journal->id_jurnal)
        ->assertSee('Penyesuaian kas')
        ->assertSee('1-1100')
        ->call('balikJurnal', $journal->id_jurnal)
        ->assertHasNoErrors();

    expect(Journal::query()->where('ref_tipe', 'KOREKSI')->where('ref_id', $journal->id_jurnal)->exists())->toBeTrue();

    Livewire::actingAs($finance)
        ->test(JournalManager::class)
        ->set('filterSumber', 'MANUAL')
        ->assertSee('Penyesuaian kas')
        ->set('filterSumber', 'OTOMATIS')
        ->assertSee('Belum ada jurnal yang cocok dengan filter.');

    Livewire::actingAs($finance)
        ->test(JournalManager::class)
        ->call('bukaFormManual')
        ->set('tgl', '2026-12-22')
        ->set('keterangan', 'Tidak seimbang')
        ->set('lines.0.id_akun', (string) $kas->id_akun)
        ->set('lines.0.debit', '100000')
        ->set('lines.0.kredit', '')
        ->set('lines.1.id_akun', (string) $pendapatan->id_akun)
        ->set('lines.1.debit', '')
        ->set('lines.1.kredit', '90000')
        ->call('simpanManual')
        ->assertHasErrors('jurnal');

    expect(Journal::query()->count())->toBe(2);
});

it('mencatat pembayaran hutang lewat Livewire dan membatasi aksi untuk Manajer', function () {
    $finance = buatPengguna(Peran::FINANCE);
    $manajer = buatPengguna(Peran::MANAJER_AKUNTANSI);

    $supplier = Supplier::factory()->create(['nama' => 'Supplier Salmon UI', 'termin_hari' => 7]);
    $po = PurchaseOrder::factory()->create(['id_supplier' => $supplier->id_supplier]);
    $gr = GoodsReceipt::factory()->create([
        'id_po' => $po->id_po,
        'tgl_terima' => '2026-11-01',
        'status_bayar' => StatusBayar::BELUM_LUNAS,
    ]);
    GrItem::factory()->create([
        'id_gr' => $gr->id_gr,
        'qty_diterima' => '4.000',
        'harga_satuan' => '1000000.00',
    ]);

    $kas = CashbankAccount::query()->where('tipe', TipeKasBank::KAS->value)->firstOrFail();

    Livewire::actingAs($manajer)
        ->test(CashbankManager::class)
        ->assertOk()
        ->assertSee('Supplier Salmon UI')
        ->assertSee('Hanya baca')
        ->call('pilihPembayaran', $gr->id_gr)
        ->assertForbidden();

    Livewire::actingAs($finance)
        ->test(CashbankManager::class)
        ->assertOk()
        ->assertSee($gr->no_gr)
        ->call('pilihPembayaran', $gr->id_gr)
        ->assertSet('formBayarOpen', true)
        ->assertSet('jumlah', '4000000.00')
        ->set('idKasbank', (string) $kas->id_kasbank)
        ->set('tgl', '2026-12-22')
        ->set('jumlah', '1500000')
        ->call('simpanPembayaran')
        ->assertHasNoErrors();

    expect(Payment::query()->count())->toBe(1);
    expect(Journal::query()->where('ref_tipe', 'PAYMENT')->count())->toBe(1);

    Livewire::actingAs($finance)
        ->test(CashbankManager::class)
        ->call('pilihPembayaran', $gr->id_gr)
        ->set('idKasbank', (string) $kas->id_kasbank)
        ->set('tgl', '2026-12-22')
        ->set('jumlah', '9999999')
        ->call('simpanPembayaran')
        ->assertHasErrors('pembayaran');

    expect(Payment::query()->count())->toBe(1);

    $saldo = collect(app(AccountingService::class)->saldoKasBank())
        ->firstWhere('id_kasbank', $kas->id_kasbank);
    expect(bccomp($saldo['saldo'], '-1500000', 2))->toBe(0);
});
