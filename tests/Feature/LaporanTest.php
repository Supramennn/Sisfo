<?php

use App\Enums\ItemKategori;
use App\Enums\JenisMenu;
use App\Enums\MetodeBayar;
use App\Enums\Peran;
use App\Enums\StatusSale;
use App\Enums\TipeMutasi;
use App\Enums\WarehouseTipe;
use App\Jobs\GenerateLaporanExport;
use App\Livewire\Laporan\LaporanManager;
use App\Models\Account;
use App\Models\GoodsReceipt;
use App\Models\GrItem;
use App\Models\Item;
use App\Models\Journal;
use App\Models\Menu;
use App\Models\Period;
use App\Models\PurchaseOrder;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Supplier;
use App\Models\Warehouse;
use App\Services\AccountingService;
use App\Services\InventoryService;
use App\Services\LaporanEksporService;
use App\Services\ReportService;
use App\Services\SalesService;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

function m7Akun(string $kode): Account
{
    return Account::query()->where('kode', $kode)->firstOrFail();
}

/**
 * @param  array<int, array{0: string, 1: string, 2: string}>  $lines
 */
function m7CatatJurnal($user, string $tgl, array $lines): Journal
{
    $payload = array_map(fn (array $line) => [
        'id_akun' => m7Akun($line[0])->id_akun,
        'debit' => $line[1],
        'kredit' => $line[2],
    ], $lines);

    return app(AccountingService::class)->catatJurnalManual([
        'tgl' => $tgl,
        'keterangan' => 'Data uji laporan',
        'lines' => $payload,
    ], $user);
}

it('menghitung laba rugi dari akun pendapatan dan beban pada periode terpilih', function () {
    $finance = buatPengguna(Peran::FINANCE);

    m7CatatJurnal($finance, '2026-12-10', [
        ['1-1100', '1100000', '0'],
        ['4-1000', '0', '1000000'],
        ['2-1200', '0', '100000'],
    ]);
    m7CatatJurnal($finance, '2026-12-10', [
        ['5-1000', '400000', '0'],
        ['1-1300', '0', '400000'],
    ]);
    m7CatatJurnal($finance, '2026-12-15', [
        ['5-2000', '50000', '0'],
        ['1-1300', '0', '50000'],
    ]);

    $period = Period::query()->where('bulan', 12)->where('tahun', 2026)->firstOrFail();
    $laporan = app(ReportService::class)->labaRugi($period);

    expect($laporan['total_pendapatan'])->toBe('1000000.00');
    expect($laporan['total_beban'])->toBe('450000.00');
    expect($laporan['laba'])->toBe('550000.00');
    expect($laporan['pendapatan'])->toHaveCount(1);
    expect($laporan['pendapatan'][0]['kode'])->toBe('4-1000');
    expect($laporan['beban'])->toHaveCount(2);
    expect(collect($laporan['beban'])->pluck('kode')->sort()->values()->all())->toBe(['5-1000', '5-2000']);
});

it('menyusun neraca seimbang dengan saldo kumulatif dan laba berjalan di ekuitas', function () {
    $finance = buatPengguna(Peran::FINANCE);

    m7CatatJurnal($finance, '2026-11-05', [
        ['1-1100', '5000000', '0'],
        ['3-1000', '0', '5000000'],
    ]);
    m7CatatJurnal($finance, '2026-12-02', [
        ['1-1300', '1000000', '0'],
        ['2-1100', '0', '1000000'],
    ]);
    m7CatatJurnal($finance, '2026-12-10', [
        ['1-1100', '1100000', '0'],
        ['4-1000', '0', '1000000'],
        ['2-1200', '0', '100000'],
    ]);
    m7CatatJurnal($finance, '2026-12-10', [
        ['5-1000', '400000', '0'],
        ['1-1300', '0', '400000'],
    ]);

    $period = Period::query()->where('bulan', 12)->where('tahun', 2026)->firstOrFail();
    $laporan = app(ReportService::class)->neraca($period);

    expect($laporan['seimbang'])->toBeTrue();
    expect(bccomp($laporan['total_aset'], $laporan['total_kewajiban_ekuitas'], 2))->toBe(0);
    expect($laporan['total_aset'])->toBe('6700000.00');
    expect($laporan['total_kewajiban'])->toBe('1100000.00');
    expect($laporan['laba_berjalan'])->toBe('600000.00');
    expect($laporan['total_ekuitas'])->toBe('5600000.00');
    expect($laporan['total_kewajiban_ekuitas'])->toBe('6700000.00');
    expect(collect($laporan['ekuitas'])->pluck('nama'))->toContain('Laba Berjalan (Belum Ditutup)');
    expect(collect($laporan['kewajiban'])->pluck('kode')->sort()->values()->all())->toBe(['2-1100', '2-1200']);
});

it('menyusun kartu stok per periode dengan saldo awal, mutasi berjalan, dan filter lokasi', function () {
    $inventory = buatPengguna(Peran::INVENTORY);
    $this->actingAs($inventory);

    $item = Item::factory()->create([
        'nama' => 'Salmon Norwegia',
        'kategori' => ItemKategori::SEAFOOD,
        'satuan_beli' => 'kg',
    ]);
    $chiller = Warehouse::factory()->create(['nama' => 'Chiller Seafood', 'tipe' => WarehouseTipe::CHILLER]);
    $kitchen = Warehouse::factory()->create(['nama' => 'Kitchen', 'tipe' => WarehouseTipe::KITCHEN]);
    $batch = buatBatchStok($item, $chiller, '10.000', '400000.00', '2026-12-30', 'SAL-7', '2026-11-20');

    $layanan = app(InventoryService::class);
    $layanan->catatMutasi('2026-11-20', $item->id_item, $batch->id_batch, $chiller->id_warehouse, TipeMutasi::GR, '10.000', '4000000.00', 'GR', 1);
    $layanan->catatMutasi('2026-12-05', $item->id_item, $batch->id_batch, $chiller->id_warehouse, TipeMutasi::WASTE, '-1.000', '-400000.00', 'WASTE', 1);
    $layanan->catatMutasi('2026-12-10', $item->id_item, $batch->id_batch, $chiller->id_warehouse, TipeMutasi::SALE, '-2.000', '-800000.00', 'SALE', 1);
    $layanan->catatMutasi('2026-12-12', $item->id_item, $batch->id_batch, $kitchen->id_warehouse, TipeMutasi::TRF_IN, '1.000', '400000.00', 'TRF', 1);

    $period = app(AccountingService::class)->buatPeriode(12, 2026);
    $laporan = app(ReportService::class)->kartuStok($period, $item->id_item);

    expect($laporan['saldo_awal_qty'])->toBe('10.000');
    expect($laporan['saldo_awal_nilai'])->toBe('4000000.00');
    expect($laporan['rows'])->toHaveCount(3);
    expect($laporan['rows'][0]['saldo_qty'])->toBe('9.000');
    expect($laporan['rows'][0]['saldo_nilai'])->toBe('3600000.00');
    expect($laporan['rows'][1]['saldo_qty'])->toBe('7.000');
    expect($laporan['rows'][1]['saldo_nilai'])->toBe('2800000.00');
    expect($laporan['rows'][2]['saldo_qty'])->toBe('8.000');
    expect($laporan['saldo_akhir_qty'])->toBe('8.000');
    expect($laporan['saldo_akhir_nilai'])->toBe('3200000.00');

    $perLokasi = app(ReportService::class)->kartuStok($period, $item->id_item, $kitchen->id_warehouse);
    expect($perLokasi['saldo_awal_qty'])->toBe('0.000');
    expect($perLokasi['rows'])->toHaveCount(1);
    expect($perLokasi['saldo_akhir_qty'])->toBe('1.000');
    expect($perLokasi['saldo_akhir_nilai'])->toBe('400000.00');
});

it('menghitung HPP per menu dari penjualan selesai dan cocok dengan HPP periode', function () {
    $period = app(AccountingService::class)->buatPeriode(12, 2026);
    $menuA = Menu::factory()->create(['nama' => 'Nigiri Salmon', 'jenis' => JenisMenu::ALA_CARTE]);
    $menuB = Menu::factory()->create(['nama' => 'Ocha', 'jenis' => JenisMenu::MINUMAN]);

    $sale1 = Sale::factory()->create(['tgl' => '2026-12-10', 'status' => StatusSale::SELESAI, 'metode_bayar' => MetodeBayar::TUNAI]);
    SaleItem::create(['id_sale' => $sale1->id_sale, 'id_menu' => $menuA->id_menu, 'qty' => '2.000', 'harga' => '100000.00', 'hpp' => '40000.00']);
    SaleItem::create(['id_sale' => $sale1->id_sale, 'id_menu' => $menuB->id_menu, 'qty' => '1.000', 'harga' => '50000.00', 'hpp' => '20000.00']);

    $sale2 = Sale::factory()->create(['tgl' => '2026-12-12', 'status' => StatusSale::SELESAI, 'metode_bayar' => MetodeBayar::KARTU]);
    SaleItem::create(['id_sale' => $sale2->id_sale, 'id_menu' => $menuA->id_menu, 'qty' => '1.000', 'harga' => '100000.00', 'hpp' => '20000.00']);

    $batal = Sale::factory()->create(['tgl' => '2026-12-12', 'status' => StatusSale::BATAL]);
    SaleItem::create(['id_sale' => $batal->id_sale, 'id_menu' => $menuA->id_menu, 'qty' => '5.000', 'harga' => '100000.00', 'hpp' => '999999.00']);

    $lama = Sale::factory()->create(['tgl' => '2026-11-30', 'status' => StatusSale::SELESAI]);
    SaleItem::create(['id_sale' => $lama->id_sale, 'id_menu' => $menuA->id_menu, 'qty' => '9.000', 'harga' => '100000.00', 'hpp' => '999999.00']);

    $laporan = app(ReportService::class)->hppPerMenu($period);

    expect($laporan['rows'])->toHaveCount(2);
    expect($laporan['rows'][0]['nama'])->toBe('Nigiri Salmon');
    expect($laporan['rows'][0]['qty'])->toBe('3.000');
    expect($laporan['rows'][0]['omzet'])->toBe('300000.00');
    expect($laporan['rows'][0]['hpp'])->toBe('60000.00');
    expect($laporan['total_qty'])->toBe('4.000');
    expect($laporan['total_omzet'])->toBe('350000.00');
    expect($laporan['total_hpp'])->toBe('80000.00');
    expect($laporan['total_margin'])->toBe('270000.00');
    expect(bccomp($laporan['total_hpp'], app(SalesService::class)->hppPeriode(12, 2026), 2))->toBe(0);
});

it('membatasi halaman laporan hanya untuk Finance dan Manajer Accounting', function () {
    $finance = buatPengguna(Peran::FINANCE);
    $manajer = buatPengguna(Peran::MANAJER_AKUNTANSI);

    foreach ([Peran::SALES, Peran::INVENTORY, Peran::PURCHASING] as $peran) {
        $pengguna = buatPengguna($peran);
        $this->actingAs($pengguna)->get('/laporan')->assertForbidden();
        $this->actingAs($pengguna)->get('/dashboard')->assertOk()->assertDontSee('Laporan');
    }

    $this->actingAs($finance)->get('/laporan')->assertOk()->assertSee('Laporan')->assertSee('Laba Rugi');
    $this->actingAs($finance)->get('/dashboard')->assertOk()->assertSee('Laporan');
    $this->actingAs($manajer)->get('/laporan')->assertOk()->assertSee('Neraca');
});

it('menampilkan KPI penjualan, HPP, nilai persediaan, dan hutang jatuh tempo di dashboard', function () {
    $finance = buatPengguna(Peran::FINANCE);
    $salesUser = buatPengguna(Peran::SALES);
    app(AccountingService::class)->buatPeriode(12, 2026);

    m7CatatJurnal($finance, '2026-12-10', [
        ['1-1100', '1100000', '0'],
        ['4-1000', '0', '1000000'],
        ['2-1200', '0', '100000'],
    ]);

    $item = Item::factory()->create(['kategori' => ItemKategori::SEAFOOD, 'satuan_beli' => 'kg']);
    $warehouse = Warehouse::factory()->create();
    buatBatchStok($item, $warehouse, '2.000', '400000.00', '2026-12-30', 'DASH-1', '2026-12-10');

    $menu = Menu::factory()->create();
    $sale = Sale::factory()->create([
        'tgl' => '2026-12-15',
        'subtotal' => '1000000.00',
        'pb1' => '100000.00',
        'total' => '1100000.00',
    ]);
    SaleItem::create([
        'id_sale' => $sale->id_sale,
        'id_menu' => $menu->id_menu,
        'qty' => '1.000',
        'harga' => '1000000.00',
        'hpp' => '350000.00',
    ]);

    $supplier = Supplier::factory()->create(['termin_hari' => 3]);
    $po = PurchaseOrder::factory()->create(['id_supplier' => $supplier->id_supplier]);
    $gr = GoodsReceipt::factory()->create([
        'id_po' => $po->id_po,
        'tgl_terima' => now()->toDateString(),
    ]);
    GrItem::factory()->create([
        'id_gr' => $gr->id_gr,
        'id_item' => $item->id_item,
        'qty_diterima' => '1.000',
        'harga_satuan' => '150000.00',
    ]);

    $this->actingAs($finance)->get('/dashboard')
        ->assertOk()
        ->assertSee('Penjualan periode')
        ->assertSee('Rp1.100.000')
        ->assertSee('HPP periode')
        ->assertSee('Rp350.000')
        ->assertSee('Nilai persediaan')
        ->assertSee('Rp800.000')
        ->assertSee('Hutang jatuh tempo 7 hari')
        ->assertSee('Rp150.000');

    $this->actingAs($salesUser)->get('/dashboard')
        ->assertOk()
        ->assertSee('Penjualan hari ini')
        ->assertDontSee('Nilai persediaan')
        ->assertDontSee('Hutang jatuh tempo 7 hari');
});

it('menampilkan laporan dan mengekspor Excel serta PDF melalui antrean yang dapat diunduh', function () {
    Storage::fake('local');
    $finance = buatPengguna(Peran::FINANCE);
    $lain = buatPengguna(Peran::FINANCE);
    $sales = buatPengguna(Peran::SALES);

    m7CatatJurnal($finance, '2026-12-10', [
        ['1-1100', '1100000', '0'],
        ['4-1000', '0', '1000000'],
        ['2-1200', '0', '100000'],
    ]);
    m7CatatJurnal($finance, '2026-12-10', [
        ['5-1000', '400000', '0'],
        ['1-1300', '0', '400000'],
    ]);
    m7CatatJurnal($finance, '2026-12-11', [
        ['5-2000', '50000', '0'],
        ['1-1300', '0', '50000'],
    ]);

    $period = Period::query()->where('bulan', 12)->where('tahun', 2026)->firstOrFail();
    $item = Item::factory()->create(['nama' => 'Salmon Laporan', 'kategori' => ItemKategori::SEAFOOD, 'satuan_beli' => 'kg']);
    $warehouse = Warehouse::factory()->create(['nama' => 'Chiller Laporan', 'tipe' => WarehouseTipe::CHILLER]);
    $batch = buatBatchStok($item, $warehouse, '2.000', '400000.00', '2026-12-30', 'LAP-7');
    $this->actingAs($finance);
    app(InventoryService::class)->catatMutasi('2026-12-10', $item->id_item, $batch->id_batch, $warehouse->id_warehouse, TipeMutasi::GR, '2.000', '800000.00', 'GR', 1);

    Livewire::actingAs($finance)
        ->test(LaporanManager::class)
        ->set('idPeriode', (string) $period->id_periode)
        ->assertSee('Laba Rugi Desember 2026')
        ->assertSee('Rp1.000.000')
        ->assertSee('Rp450.000')
        ->assertSee('Rp550.000')
        ->call('setTab', 'neraca')
        ->assertSee('Neraca per 31 Des 2026')
        ->assertSee('Seimbang')
        ->call('setTab', 'kartu_stok')
        ->assertSee('Pilih item terlebih dahulu')
        ->call('eksporPdf')
        ->assertHasErrors('laporan')
        ->set('idItem', (string) $item->id_item)
        ->assertSee('Kartu Stok Salmon Laporan')
        ->assertSee('Saldo awal')
        ->call('setTab', 'hpp_menu')
        ->call('eksporExcel')
        ->assertHasNoErrors()
        ->assertSee('Notifikasi Laporan')
        ->assertSee('Unduh XLSX');

    $layanan = app(LaporanEksporService::class);
    $notifXlsx = collect($layanan->notifikasi($finance->id_user))->firstWhere('format', 'xlsx');
    expect($notifXlsx)->not->toBeNull();
    expect($notifXlsx['status'])->toBe('siap');
    expect($notifXlsx['nama_berkas'])->toBe('hpp-per-menu-desember-2026.xlsx');
    Storage::disk('local')->assertExists($notifXlsx['berkas']);
    expect(str_starts_with(Storage::disk('local')->get($notifXlsx['berkas']), 'PK'))->toBeTrue();

    Livewire::actingAs($finance)
        ->test(LaporanManager::class)
        ->set('idPeriode', (string) $period->id_periode)
        ->call('setTab', 'kartu_stok')
        ->set('idItem', (string) $item->id_item)
        ->call('eksporPdf')
        ->assertHasNoErrors()
        ->assertSee('Unduh PDF');

    $notifPdf = collect($layanan->notifikasi($finance->id_user))->firstWhere('format', 'pdf');
    expect($notifPdf)->not->toBeNull();
    expect($notifPdf['status'])->toBe('siap');
    expect($notifPdf['nama_berkas'])->toBe('kartu-stok-salmon-laporan-desember-2026.pdf');
    Storage::disk('local')->assertExists($notifPdf['berkas']);
    expect(str_starts_with(Storage::disk('local')->get($notifPdf['berkas']), '%PDF'))->toBeTrue();

    $this->actingAs($finance)->get('/dashboard')
        ->assertOk()
        ->assertSee('Ringkasan Akuntansi Desember 2026')
        ->assertSee('Rp550.000')
        ->assertSee('Laporan siap diunduh')
        ->assertSee('Kartu Stok Desember 2026 (PDF)');

    $download = $this->actingAs($finance)->get(route('laporan.unduh', $notifXlsx['token']));
    $download->assertOk();
    expect((string) $download->headers->get('content-disposition'))->toContain('hpp-per-menu-desember-2026.xlsx');

    $this->actingAs($lain)->get(route('laporan.unduh', $notifXlsx['token']))->assertNotFound();
    $this->actingAs($sales)->get(route('laporan.unduh', $notifXlsx['token']))->assertForbidden();
});

it('mengantrekan ekspor laporan dan menampilkan status diproses', function () {
    Queue::fake();
    $finance = buatPengguna(Peran::FINANCE);
    app(AccountingService::class)->buatPeriode(12, 2026);

    Livewire::actingAs($finance)
        ->test(LaporanManager::class)
        ->call('eksporExcel')
        ->assertHasNoErrors()
        ->assertSee('Diproses');

    Queue::assertPushed(GenerateLaporanExport::class, function (GenerateLaporanExport $job) use ($finance) {
        return $job->idUser === $finance->id_user && $job->jenis === 'laba_rugi' && $job->format === 'xlsx';
    });

    $notif = app(LaporanEksporService::class)->notifikasi($finance->id_user);
    expect($notif)->toHaveCount(1);
    expect($notif[0]['status'])->toBe('proses');
});
