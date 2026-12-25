<?php

use App\Enums\AksiAudit;
use App\Enums\ItemKategori;
use App\Enums\JenisKoreksiSale;
use App\Enums\JenisMenu;
use App\Enums\MetodeBayar;
use App\Enums\Peran;
use App\Enums\PeriodeStatus;
use App\Enums\StatusSale;
use App\Enums\TipeMutasi;
use App\Enums\WarehouseTipe;
use App\Livewire\Penjualan\KoreksiPenjualan;
use App\Models\Account;
use App\Models\AuditLog;
use App\Models\Batch;
use App\Models\Item;
use App\Models\Journal;
use App\Models\JournalLine;
use App\Models\Menu;
use App\Models\Period;
use App\Models\Recipe;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SaleReturn;
use App\Models\SaleReturnItem;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\InventoryService;
use App\Services\ReportService;
use App\Services\SalesService;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;

afterEach(function () {
    Carbon::setTestNow();
});

function kpItem(
    string $nama,
    ItemKategori $kategori,
    string $satuanBeli = 'kg',
    string $satuanPakai = 'g',
    string $konversi = '1000.000',
): Item {
    return Item::factory()->create([
        'kode' => 'KP-'.fake()->unique()->bothify('???-###'),
        'nama' => $nama,
        'kategori' => $kategori,
        'satuan_beli' => $satuanBeli,
        'satuan_pakai' => $satuanPakai,
        'konversi' => $konversi,
    ]);
}

/**
 * @param  array<int, array{0: Item, 1: string, 2?: string}>  $resep
 */
function kpMenu(string $nama, JenisMenu $jenis, string $hargaJual, array $resep): Menu
{
    $menu = Menu::factory()->create([
        'nama' => $nama,
        'jenis' => $jenis,
        'harga_jual' => $hargaJual,
        'aktif' => true,
    ]);

    foreach ($resep as $baris) {
        Recipe::factory()->create([
            'id_menu' => $menu->id_menu,
            'id_item' => $baris[0]->id_item,
            'qty_bersih' => $baris[1],
            'yield_persen' => $baris[2] ?? '100.00',
        ]);
    }

    return $menu;
}

function kpAkun(string $kode): Account
{
    return Account::query()->where('kode', $kode)->firstOrFail();
}

function kpJurnal(string $tipe, int $id): ?Journal
{
    return Journal::query()
        ->where('ref_tipe', $tipe)
        ->where('ref_id', $id)
        ->with('lines')
        ->first();
}

function kpBaris(Journal $journal, string $kode): ?JournalLine
{
    return $journal->lines->firstWhere('id_akun', kpAkun($kode)->id_akun);
}

function kpTotalJurnal(Journal $journal): array
{
    $debit = '0.00';
    $kredit = '0.00';

    foreach ($journal->lines as $line) {
        $debit = bcadd($debit, (string) $line->debit, 2);
        $kredit = bcadd($kredit, (string) $line->kredit, 2);
    }

    return ['debit' => $debit, 'kredit' => $kredit];
}

/**
 * @return array{0: Warehouse, 1: Item, 2: Batch, 3: Batch, 4: Menu, 5: Sale}
 */
function kpSkenarioSalmon(User $sales): array
{
    $kitchen = Warehouse::factory()->create(['nama' => 'Kitchen', 'tipe' => WarehouseTipe::KITCHEN]);
    $salmon = kpItem('Salmon Norwegia', ItemKategori::SEAFOOD);
    $batchA = buatBatchStok($salmon, $kitchen, '0.060', '400000.00', '2026-12-23', 'SAL-A', '2026-12-22');
    $batchB = buatBatchStok($salmon, $kitchen, '0.500', '410000.00', '2026-12-27', 'SAL-B', '2026-12-22');
    $menu = kpMenu('Nigiri Salmon', JenisMenu::ALA_CARTE, '1000000.00', [[$salmon, '100.000', '100.00']]);

    $aktif = CarbonImmutable::now();
    $sale = app(SalesService::class)->catat([
        'tgl' => $aktif->toDateString(),
        'id_user' => $sales->id_user,
        'metode_bayar' => MetodeBayar::TUNAI->value,
        'items' => [['id_menu' => $menu->id_menu, 'qty' => '1']],
    ]);

    return [$kitchen, $salmon, $batchA, $batchB, $menu, $sale];
}

it('melakukan void penuh penjualan selesai dengan stok, jurnal balik, laporan net, dan audit', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-22 10:00:00'));

    $sales = buatPengguna(Peran::SALES);
    $this->actingAs($sales);

    [$kitchen, $salmon, $batchA, $batchB, $menu, $sale] = kpSkenarioSalmon($sales);
    $inventory = app(InventoryService::class);

    expect(bccomp((string) $sale->subtotal, '1000000', 2))->toBe(0);
    expect(bccomp((string) $sale->pb1, '100000', 2))->toBe(0);
    expect(bccomp((string) $sale->total, '1100000', 2))->toBe(0);
    expect(bccomp((string) $sale->items()->firstOrFail()->hpp, '40400', 2))->toBe(0);
    expect(bccomp($inventory->saldoBatch($kitchen->id_warehouse, $batchA->id_batch), '0', 3))->toBe(0);
    expect(bccomp($inventory->saldoBatch($kitchen->id_warehouse, $batchB->id_batch), '0.460', 3))->toBe(0);

    $saleAsli = $sale->fresh()->getAttributes();
    $itemAsli = SaleItem::query()->where('id_sale', $sale->id_sale)->firstOrFail()->getAttributes();

    $retur = app(SalesService::class)->voidPenuh($sale, '  Pesanan dibatalkan pelanggan  ', $sales);

    expect($retur->no_retur)->toBe('VD-0001');
    expect($retur->jenis)->toBe(JenisKoreksiSale::VOID);
    expect($retur->tgl->toDateString())->toBe('2026-12-22');
    expect((int) $retur->id_user)->toBe($sales->id_user);
    expect($retur->alasan)->toBe('Pesanan dibatalkan pelanggan');
    expect(bccomp((string) $retur->subtotal, '1000000', 2))->toBe(0);
    expect(bccomp((string) $retur->pb1, '100000', 2))->toBe(0);
    expect(bccomp((string) $retur->total, '1100000', 2))->toBe(0);
    expect(bccomp((string) $retur->hpp, '40400', 2))->toBe(0);
    expect($retur->items)->toHaveCount(1);
    expect(bccomp((string) $retur->items->first()->qty, '1', 3))->toBe(0);
    expect(bccomp((string) $retur->items->first()->harga, '1000000', 2))->toBe(0);
    expect(bccomp((string) $retur->items->first()->hpp, '40400', 2))->toBe(0);

    expect($sale->fresh()->getAttributes())->toBe($saleAsli);
    expect(SaleItem::query()->where('id_sale', $sale->id_sale)->firstOrFail()->getAttributes())->toBe($itemAsli);

    expect(bccomp($inventory->saldoBatch($kitchen->id_warehouse, $batchA->id_batch), '0.060', 3))->toBe(0);
    expect(bccomp($inventory->saldoBatch($kitchen->id_warehouse, $batchB->id_batch), '0.500', 3))->toBe(0);

    $mutasiBalik = StockMovement::query()
        ->where('ref_tipe', 'SALE_RETURN')
        ->where('ref_id', $retur->id_sale_return)
        ->orderBy('id_mutasi')
        ->get();

    expect($mutasiBalik)->toHaveCount(2);
    expect($mutasiBalik[0]->tipe_mutasi)->toBe(TipeMutasi::SALE_RETURN);
    expect($mutasiBalik[0]->id_batch)->toBe($batchA->id_batch);
    expect(bccomp((string) $mutasiBalik[0]->qty, '0.060', 3))->toBe(0);
    expect(bccomp((string) $mutasiBalik[0]->nilai, '24000', 2))->toBe(0);
    expect($mutasiBalik[0]->tgl->toDateString())->toBe('2026-12-22');
    expect($mutasiBalik[1]->id_batch)->toBe($batchB->id_batch);
    expect(bccomp((string) $mutasiBalik[1]->qty, '0.040', 3))->toBe(0);
    expect(bccomp((string) $mutasiBalik[1]->nilai, '16400', 2))->toBe(0);

    $jurnal = kpJurnal('SALE_RETURN', (int) $retur->id_sale_return);
    expect($jurnal)->not->toBeNull();
    expect($jurnal->tgl->toDateString())->toBe('2026-12-22');
    expect((int) $jurnal->id_user)->toBe($sales->id_user);
    expect(bccomp((string) kpBaris($jurnal, '4-1000')->debit, '1000000', 2))->toBe(0);
    expect(bccomp((string) kpBaris($jurnal, '2-1200')->debit, '100000', 2))->toBe(0);
    expect(bccomp((string) kpBaris($jurnal, '1-1100')->kredit, '1100000', 2))->toBe(0);
    expect(bccomp((string) kpBaris($jurnal, '1-1300')->debit, '40400', 2))->toBe(0);
    expect(bccomp((string) kpBaris($jurnal, '5-1000')->kredit, '40400', 2))->toBe(0);
    $total = kpTotalJurnal($jurnal);
    expect(bccomp($total['debit'], $total['kredit'], 2))->toBe(0);

    $jurnalAsli = kpJurnal('SALE', (int) $sale->id_sale);
    expect($jurnalAsli)->not->toBeNull();
    expect(bccomp((string) kpBaris($jurnalAsli, '4-1000')->kredit, '1000000', 2))->toBe(0);
    expect(bccomp((string) kpBaris($jurnalAsli, '5-1000')->debit, '40400', 2))->toBe(0);

    $salesService = app(SalesService::class);
    expect(bccomp($salesService->hppPeriode(12, 2026), '0', 2))->toBe(0);
    expect(bccomp($salesService->totalPenjualanPeriode(12, 2026), '0', 2))->toBe(0);
    expect($salesService->hppPerMenu('2026-12-01', '2026-12-31'))->toBe([]);

    $period = Period::query()->where('bulan', 12)->where('tahun', 2026)->firstOrFail();
    $laporanHpp = app(ReportService::class)->hppPerMenu($period);
    expect($laporanHpp['rows'])->toBe([]);
    expect(bccomp($laporanHpp['total_qty'], '0', 3))->toBe(0);
    expect(bccomp($laporanHpp['total_hpp'], '0', 2))->toBe(0);
    expect(bccomp($laporanHpp['total_omzet'], '0', 2))->toBe(0);

    $labaRugi = app(ReportService::class)->labaRugi($period);
    expect(bccomp($labaRugi['total_pendapatan'], '0', 2))->toBe(0);
    expect(bccomp($labaRugi['total_beban'], '0', 2))->toBe(0);
    expect(bccomp($labaRugi['laba'], '0', 2))->toBe(0);

    $audit = AuditLog::query()
        ->where('tabel', 'sale_returns')
        ->where('id_record', $retur->id_sale_return)
        ->where('aksi', AksiAudit::CREATE->value)
        ->first();

    expect($audit)->not->toBeNull();
    expect((int) $audit->id_user)->toBe($sales->id_user);
    expect(AuditLog::query()->where('tabel', 'sale_return_items')->where('aksi', AksiAudit::CREATE->value)->count())->toBe(1);
});

it('melakukan retur sebagian bertahap lintas batch dengan HPP aktual dan laporan net', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-22 10:00:00'));

    $sales = buatPengguna(Peran::SALES);
    $this->actingAs($sales);

    [$kitchen, $salmon, $batchA, $batchB, $menu, $sale] = kpSkenarioSalmon($sales);
    $saleItem = $sale->items()->firstOrFail();
    $service = app(SalesService::class);
    $inventory = app(InventoryService::class);

    $pertama = $service->returSebagian($sale, [
        ['id_sale_item' => $saleItem->id_sale_item, 'qty' => '0.5'],
    ], 'Porsi tidak habis', $sales);

    expect($pertama->no_retur)->toBe('RT-0001');
    expect($pertama->jenis)->toBe(JenisKoreksiSale::RETUR);
    expect(bccomp((string) $pertama->subtotal, '500000', 2))->toBe(0);
    expect(bccomp((string) $pertama->pb1, '50000', 2))->toBe(0);
    expect(bccomp((string) $pertama->total, '550000', 2))->toBe(0);
    expect(bccomp((string) $pertama->hpp, '20000', 2))->toBe(0);
    expect(bccomp($inventory->saldoBatch($kitchen->id_warehouse, $batchA->id_batch), '0.050', 3))->toBe(0);
    expect(bccomp($inventory->saldoBatch($kitchen->id_warehouse, $batchB->id_batch), '0.460', 3))->toBe(0);

    $jurnalPertama = kpJurnal('SALE_RETURN', (int) $pertama->id_sale_return);
    expect(bccomp((string) kpBaris($jurnalPertama, '4-1000')->debit, '500000', 2))->toBe(0);
    expect(bccomp((string) kpBaris($jurnalPertama, '2-1200')->debit, '50000', 2))->toBe(0);
    expect(bccomp((string) kpBaris($jurnalPertama, '1-1100')->kredit, '550000', 2))->toBe(0);
    expect(bccomp((string) kpBaris($jurnalPertama, '1-1300')->debit, '20000', 2))->toBe(0);
    expect(bccomp((string) kpBaris($jurnalPertama, '5-1000')->kredit, '20000', 2))->toBe(0);

    expect(bccomp($service->hppPeriode(12, 2026), '20400', 2))->toBe(0);
    expect(bccomp($service->totalPenjualanPeriode(12, 2026), '550000', 2))->toBe(0);
    $perMenu = $service->hppPerMenu('2026-12-01', '2026-12-31');
    expect($perMenu)->toHaveCount(1);
    expect(bccomp($perMenu[0]['hpp'], '20400', 2))->toBe(0);

    $period = Period::query()->where('bulan', 12)->where('tahun', 2026)->firstOrFail();
    $laporan = app(ReportService::class)->hppPerMenu($period);
    expect($laporan['rows'])->toHaveCount(1);
    expect($laporan['rows'][0]['nama'])->toBe('Nigiri Salmon');
    expect(bccomp($laporan['rows'][0]['qty'], '0.5', 3))->toBe(0);
    expect(bccomp($laporan['rows'][0]['omzet'], '500000', 2))->toBe(0);
    expect(bccomp($laporan['rows'][0]['hpp'], '20400', 2))->toBe(0);
    expect(bccomp($laporan['rows'][0]['margin'], '479600', 2))->toBe(0);
    expect(bccomp($laporan['total_qty'], '0.5', 3))->toBe(0);
    expect(bccomp($laporan['total_hpp'], '20400', 2))->toBe(0);
    expect(bccomp($laporan['total_hpp'], $service->hppPeriode(12, 2026), 2))->toBe(0);

    $kedua = $service->returSebagian($sale, [
        ['id_sale_item' => $saleItem->id_sale_item, 'qty' => '0.5'],
    ], 'Sisa porsi juga diretur', $sales);

    expect($kedua->no_retur)->toBe('RT-0002');
    expect(bccomp((string) $kedua->subtotal, '500000', 2))->toBe(0);
    expect(bccomp((string) $kedua->pb1, '50000', 2))->toBe(0);
    expect(bccomp((string) $kedua->total, '550000', 2))->toBe(0);
    expect(bccomp((string) $kedua->hpp, '20400', 2))->toBe(0);
    expect(bccomp($inventory->saldoBatch($kitchen->id_warehouse, $batchA->id_batch), '0.060', 3))->toBe(0);
    expect(bccomp($inventory->saldoBatch($kitchen->id_warehouse, $batchB->id_batch), '0.500', 3))->toBe(0);

    $jurnalKedua = kpJurnal('SALE_RETURN', (int) $kedua->id_sale_return);
    expect(bccomp((string) kpBaris($jurnalKedua, '1-1300')->debit, '20400', 2))->toBe(0);
    expect(bccomp((string) kpBaris($jurnalKedua, '5-1000')->kredit, '20400', 2))->toBe(0);
    expect(bccomp((string) kpBaris($jurnalKedua, '4-1000')->debit, '500000', 2))->toBe(0);
    expect(bccomp((string) kpBaris($jurnalKedua, '1-1100')->kredit, '550000', 2))->toBe(0);
    $totalKedua = kpTotalJurnal($jurnalKedua);
    expect(bccomp($totalKedua['debit'], $totalKedua['kredit'], 2))->toBe(0);

    expect(bccomp($service->hppPeriode(12, 2026), '0', 2))->toBe(0);
    expect(bccomp($service->totalPenjualanPeriode(12, 2026), '0', 2))->toBe(0);
    expect($service->hppPerMenu('2026-12-01', '2026-12-31'))->toBe([]);

    expect(bccomp((string) $sale->fresh()->items()->firstOrFail()->hpp, '40400', 2))->toBe(0);
    expect(bccomp((string) $sale->fresh()->total, '1100000', 2))->toBe(0);
});

it('menolak retur berlebih, void setelah retur, alasan kosong, dan penjualan belum selesai', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-22 10:00:00'));

    $sales = buatPengguna(Peran::SALES);
    $this->actingAs($sales);

    [$kitchen, $salmon, $batchA, $batchB, $menu, $sale] = kpSkenarioSalmon($sales);
    $saleItem = $sale->items()->firstOrFail();
    $service = app(SalesService::class);
    $inventory = app(InventoryService::class);

    $baseline = [
        'retur' => SaleReturn::query()->count(),
        'item_retur' => SaleReturnItem::query()->count(),
        'mutasi' => StockMovement::query()->count(),
        'jurnal' => Journal::query()->count(),
        'baris_jurnal' => JournalLine::query()->count(),
        'audit' => AuditLog::query()->count(),
    ];

    $cekTetap = function () use ($baseline, $inventory, $kitchen, $batchA, $batchB) {
        expect(SaleReturn::query()->count())->toBe($baseline['retur']);
        expect(SaleReturnItem::query()->count())->toBe($baseline['item_retur']);
        expect(StockMovement::query()->count())->toBe($baseline['mutasi']);
        expect(Journal::query()->count())->toBe($baseline['jurnal']);
        expect(JournalLine::query()->count())->toBe($baseline['baris_jurnal']);
        expect(AuditLog::query()->count())->toBe($baseline['audit']);
        expect(bccomp($inventory->saldoBatch($kitchen->id_warehouse, $batchA->id_batch), '0', 3))->toBe(0);
        expect(bccomp($inventory->saldoBatch($kitchen->id_warehouse, $batchB->id_batch), '0.460', 3))->toBe(0);
    };

    expect(fn () => $service->voidPenuh($sale, '   ', $sales))->toThrow(InvalidArgumentException::class);
    expect(fn () => $service->voidPenuh($sale, str_repeat('a', 256), $sales))->toThrow(InvalidArgumentException::class);
    expect(fn () => $service->returSebagian($sale, [], 'Alasan', $sales))->toThrow(InvalidArgumentException::class);
    expect(fn () => $service->returSebagian($sale, [
        ['id_sale_item' => 999999, 'qty' => '1'],
    ], 'Alasan', $sales))->toThrow(InvalidArgumentException::class);
    expect(fn () => $service->returSebagian($sale, [
        ['id_sale_item' => $saleItem->id_sale_item, 'qty' => '0'],
    ], 'Alasan', $sales))->toThrow(InvalidArgumentException::class);
    $cekTetap();

    $service->returSebagian($sale, [
        ['id_sale_item' => $saleItem->id_sale_item, 'qty' => '0.4'],
    ], 'Retur pertama', $sales);

    $setelahRetur = [
        'retur' => SaleReturn::query()->count(),
        'item_retur' => SaleReturnItem::query()->count(),
        'mutasi' => StockMovement::query()->count(),
        'jurnal' => Journal::query()->count(),
        'baris_jurnal' => JournalLine::query()->count(),
        'audit' => AuditLog::query()->count(),
    ];

    expect(fn () => $service->returSebagian($sale, [
        ['id_sale_item' => $saleItem->id_sale_item, 'qty' => '0.7'],
    ], 'Melebihi sisa', $sales))->toThrow(DomainException::class, 'melebihi sisa');

    expect(fn () => $service->voidPenuh($sale, 'Void setelah retur', $sales))
        ->toThrow(DomainException::class, 'sudah memiliki retur');

    expect(SaleReturn::query()->count())->toBe($setelahRetur['retur']);
    expect(SaleReturnItem::query()->count())->toBe($setelahRetur['item_retur']);
    expect(StockMovement::query()->count())->toBe($setelahRetur['mutasi']);
    expect(Journal::query()->count())->toBe($setelahRetur['jurnal']);
    expect(JournalLine::query()->count())->toBe($setelahRetur['baris_jurnal']);
    expect(AuditLog::query()->count())->toBe($setelahRetur['audit']);
    expect(bccomp($inventory->saldoBatch($kitchen->id_warehouse, $batchA->id_batch), '0.040', 3))->toBe(0);
    expect(bccomp($inventory->saldoBatch($kitchen->id_warehouse, $batchB->id_batch), '0.460', 3))->toBe(0);

    $menunggu = Sale::factory()->create([
        'tgl' => '2026-12-22',
        'status' => StatusSale::MENUNGGU_STOK,
        'id_user' => $sales->id_user,
    ]);
    expect(fn () => $service->voidPenuh($menunggu, 'Belum selesai', $sales))
        ->toThrow(DomainException::class, 'berstatus SELESAI');

    $batal = Sale::factory()->create([
        'tgl' => '2026-12-22',
        'status' => StatusSale::BATAL,
        'id_user' => $sales->id_user,
    ]);
    expect(fn () => $service->voidPenuh($batal, 'Sudah batal', $sales))
        ->toThrow(DomainException::class, 'berstatus SELESAI');
});

it('membatasi koreksi penjualan: Sales hanya hari yang sama, Manajer Accounting tanggal lama', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-22 10:00:00'));

    $sales = buatPengguna(Peran::SALES);
    $manajer = buatPengguna(Peran::MANAJER_AKUNTANSI);
    $this->actingAs($sales);

    [$kitchen, $salmon, $batchA, $batchB, $menu, $sale] = kpSkenarioSalmon($sales);
    $inventory = app(InventoryService::class);
    $service = app(SalesService::class);

    expect(Gate::forUser($sales)->allows('koreksi', $sale))->toBeTrue();
    expect(Gate::forUser($manajer)->allows('koreksi', $sale))->toBeTrue();

    $this->travelTo(CarbonImmutable::parse('2026-12-23 10:00:00'));

    expect(Gate::forUser($sales)->allows('koreksi', $sale))->toBeFalse();
    expect(Gate::forUser($manajer)->allows('koreksi', $sale))->toBeTrue();

    expect(fn () => $service->voidPenuh($sale, 'Salah tanggal', $sales))
        ->toThrow(AuthorizationException::class);
    expect(fn () => $service->voidPenuh($sale, 'Tanpa pengguna eksplisit'))
        ->toThrow(AuthorizationException::class);
    expect(SaleReturn::query()->count())->toBe(0);

    $this->actingAs($manajer);
    $retur = $service->voidPenuh($sale, 'Koreksi oleh manajer untuk transaksi kemarin', $manajer);

    expect($retur->tgl->toDateString())->toBe('2026-12-23');
    expect((int) $retur->id_user)->toBe($manajer->id_user);
    expect($sale->fresh()->tgl->toDateString())->toBe('2026-12-22');
    expect(bccomp($inventory->saldoBatch($kitchen->id_warehouse, $batchA->id_batch), '0.060', 3))->toBe(0);
    expect(bccomp($inventory->saldoBatch($kitchen->id_warehouse, $batchB->id_batch), '0.500', 3))->toBe(0);

    $jurnal = kpJurnal('SALE_RETURN', (int) $retur->id_sale_return);
    expect($jurnal->tgl->toDateString())->toBe('2026-12-23');
    expect((int) $jurnal->id_user)->toBe($manajer->id_user);
});

it('menolak koreksi saat periode koreksi ditutup dan mengizinkan koreksi tanggal lama pada periode asal yang sudah tutup', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-22 10:00:00'));

    $sales = buatPengguna(Peran::SALES);
    $manajer = buatPengguna(Peran::MANAJER_AKUNTANSI);
    $this->actingAs($sales);

    [$kitchen, $salmon, $batchA, $batchB, $menu, $sale] = kpSkenarioSalmon($sales);
    $inventory = app(InventoryService::class);
    $service = app(SalesService::class);

    $periodeDes = Period::query()->where('bulan', 12)->where('tahun', 2026)->firstOrFail();
    $periodeDes->update(['status' => PeriodeStatus::TUTUP->value]);

    $this->travelTo(CarbonImmutable::parse('2027-01-05 10:00:00'));
    $periodeJan = Period::factory()->create([
        'bulan' => 1,
        'tahun' => 2027,
        'status' => PeriodeStatus::TUTUP,
    ]);

    $this->actingAs($manajer);
    expect(fn () => $service->voidPenuh($sale, 'Periode Januari tutup', $manajer))
        ->toThrow(DomainException::class, 'sudah ditutup');

    expect(SaleReturn::query()->count())->toBe(0);
    expect(bccomp($inventory->saldoBatch($kitchen->id_warehouse, $batchA->id_batch), '0', 3))->toBe(0);
    expect(bccomp($inventory->saldoBatch($kitchen->id_warehouse, $batchB->id_batch), '0.460', 3))->toBe(0);

    $periodeJan->update(['status' => PeriodeStatus::BUKA->value]);

    $retur = $service->voidPenuh($sale, 'Koreksi Desember setelah periode asal ditutup', $manajer);

    expect($retur->tgl->toDateString())->toBe('2027-01-05');
    expect($sale->fresh()->tgl->toDateString())->toBe('2026-12-22');
    expect($sale->fresh()->status)->toBe(StatusSale::SELESAI);
    expect(bccomp($inventory->saldoBatch($kitchen->id_warehouse, $batchA->id_batch), '0.060', 3))->toBe(0);
    expect(bccomp($inventory->saldoBatch($kitchen->id_warehouse, $batchB->id_batch), '0.500', 3))->toBe(0);

    $jurnal = kpJurnal('SALE_RETURN', (int) $retur->id_sale_return);
    expect($jurnal->tgl->toDateString())->toBe('2027-01-05');
    expect((int) $jurnal->id_periode)->toBe($periodeJan->id_periode);

    expect(bccomp($service->hppPeriode(12, 2026), '40400', 2))->toBe(0);
    expect(bccomp($service->totalPenjualanPeriode(12, 2026), '1100000', 2))->toBe(0);
    expect(bccomp($service->hppPeriode(1, 2027), '-40400', 2))->toBe(0);
    expect(bccomp($service->totalPenjualanPeriode(1, 2027), '-1100000', 2))->toBe(0);
});

it('mengembalikan stok beberapa kategori dan membalik jurnal HPP sesuai akun kategori', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-22 10:00:00'));

    $sales = buatPengguna(Peran::SALES);
    $this->actingAs($sales);

    $kitchen = Warehouse::factory()->create(['nama' => 'Kitchen', 'tipe' => WarehouseTipe::KITCHEN]);
    $salmon = kpItem('Salmon Norwegia', ItemKategori::SEAFOOD);
    $nori = kpItem('Nori', ItemKategori::KERING, 'pack', 'lembar', '50.000');

    $batchSalmonA = buatBatchStok($salmon, $kitchen, '0.060', '400000.00', '2026-12-23', 'SAL-M1', '2026-12-22');
    $batchSalmonB = buatBatchStok($salmon, $kitchen, '0.500', '410000.00', '2026-12-27', 'SAL-M2', '2026-12-22');
    $batchNori = buatBatchStok($nori, $kitchen, '1.000', '50000.00', '2027-01-31', 'NORI-M1', '2026-12-22');

    $nigiri = kpMenu('Nigiri Salmon', JenisMenu::ALA_CARTE, '1000000.00', [[$salmon, '100.000', '100.00']]);
    $maki = kpMenu('Maki Nori', JenisMenu::ALA_CARTE, '300000.00', [[$nori, '2.000', '100.00']]);

    $sale = app(SalesService::class)->catat([
        'tgl' => '2026-12-22',
        'id_user' => $sales->id_user,
        'metode_bayar' => MetodeBayar::KARTU->value,
        'items' => [
            ['id_menu' => $nigiri->id_menu, 'qty' => '1'],
            ['id_menu' => $maki->id_menu, 'qty' => '1'],
        ],
    ]);

    expect(bccomp((string) $sale->subtotal, '1300000', 2))->toBe(0);
    expect(bccomp((string) $sale->pb1, '130000', 2))->toBe(0);
    expect(bccomp((string) $sale->total, '1430000', 2))->toBe(0);

    $inventory = app(InventoryService::class);
    expect(bccomp($inventory->saldoBatch($kitchen->id_warehouse, $batchNori->id_batch), '0.960', 3))->toBe(0);

    $retur = app(SalesService::class)->voidPenuh($sale, 'Batal semua pesanan', $sales);

    expect(bccomp((string) $retur->hpp, '42400', 2))->toBe(0);
    expect($retur->items)->toHaveCount(2);
    expect(bccomp($inventory->saldoBatch($kitchen->id_warehouse, $batchSalmonA->id_batch), '0.060', 3))->toBe(0);
    expect(bccomp($inventory->saldoBatch($kitchen->id_warehouse, $batchSalmonB->id_batch), '0.500', 3))->toBe(0);
    expect(bccomp($inventory->saldoBatch($kitchen->id_warehouse, $batchNori->id_batch), '1.000', 3))->toBe(0);

    $jurnal = kpJurnal('SALE_RETURN', (int) $retur->id_sale_return);
    expect(bccomp((string) kpBaris($jurnal, '4-1000')->debit, '1300000', 2))->toBe(0);
    expect(bccomp((string) kpBaris($jurnal, '2-1200')->debit, '130000', 2))->toBe(0);
    expect(bccomp((string) kpBaris($jurnal, '1-1200')->kredit, '1430000', 2))->toBe(0);
    expect(bccomp((string) kpBaris($jurnal, '1-1300')->debit, '40400', 2))->toBe(0);
    expect(bccomp((string) kpBaris($jurnal, '1-1310')->debit, '2000', 2))->toBe(0);
    expect(bccomp((string) kpBaris($jurnal, '5-1000')->kredit, '42400', 2))->toBe(0);

    $total = kpTotalJurnal($jurnal);
    expect(bccomp($total['debit'], $total['kredit'], 2))->toBe(0);
    expect(bccomp(app(SalesService::class)->hppPeriode(12, 2026), '0', 2))->toBe(0);
});

it('membatalkan seluruh koreksi bila posting gagal di tengah', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-22 10:00:00'));

    $sales = buatPengguna(Peran::SALES);
    $this->actingAs($sales);

    [$kitchen, $salmon, $batchA, $batchB, $menu, $sale] = kpSkenarioSalmon($sales);

    $baseline = [
        'retur' => SaleReturn::query()->count(),
        'item_retur' => SaleReturnItem::query()->count(),
        'mutasi' => StockMovement::query()->count(),
        'jurnal' => Journal::query()->count(),
        'baris_jurnal' => JournalLine::query()->count(),
        'audit' => AuditLog::query()->count(),
    ];

    $palsu = new class extends InventoryService
    {
        public int $panggilan = 0;

        public function catatMutasi(
            string $tgl,
            int $idItem,
            int $idBatch,
            int $idWarehouse,
            TipeMutasi $tipe,
            string $qtyBertanda,
            string $nilaiBertanda,
            string $refTipe,
            int $refId,
        ): StockMovement {
            $this->panggilan++;

            if ($this->panggilan === 2) {
                throw new RuntimeException('Gagal di tengah posting koreksi.');
            }

            return parent::catatMutasi(
                $tgl,
                $idItem,
                $idBatch,
                $idWarehouse,
                $tipe,
                $qtyBertanda,
                $nilaiBertanda,
                $refTipe,
                $refId,
            );
        }
    };

    $this->app->instance(InventoryService::class, $palsu);

    expect(fn () => app(SalesService::class)->voidPenuh($sale, 'Uji rollback', $sales))
        ->toThrow(RuntimeException::class, 'Gagal di tengah posting koreksi.');

    expect(SaleReturn::query()->count())->toBe($baseline['retur']);
    expect(SaleReturnItem::query()->count())->toBe($baseline['item_retur']);
    expect(StockMovement::query()->count())->toBe($baseline['mutasi']);
    expect(Journal::query()->count())->toBe($baseline['jurnal']);
    expect(JournalLine::query()->count())->toBe($baseline['baris_jurnal']);
    expect(AuditLog::query()->count())->toBe($baseline['audit']);

    $inventory = app(InventoryService::class);
    expect(bccomp($inventory->saldoBatch($kitchen->id_warehouse, $batchA->id_batch), '0', 3))->toBe(0);
    expect(bccomp($inventory->saldoBatch($kitchen->id_warehouse, $batchB->id_batch), '0.460', 3))->toBe(0);
});

it('menolak koreksi penjualan lama yang tidak memiliki item atau mutasi stok asli', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-22 10:00:00'));

    $sales = buatPengguna(Peran::SALES);
    $this->actingAs($sales);
    $service = app(SalesService::class);

    $tanpaItem = Sale::factory()->create([
        'tgl' => '2026-12-22',
        'status' => StatusSale::SELESAI,
        'id_user' => $sales->id_user,
        'subtotal' => '100000.00',
        'pb1' => '10000.00',
        'total' => '110000.00',
    ]);

    expect(fn () => $service->voidPenuh($tanpaItem, 'Data lama tanpa item', $sales))
        ->toThrow(DomainException::class, 'tidak memiliki item');

    $kitchen = Warehouse::factory()->create(['nama' => 'Kitchen', 'tipe' => WarehouseTipe::KITCHEN]);
    $salmon = kpItem('Salmon Norwegia', ItemKategori::SEAFOOD);
    $menu = kpMenu('Nigiri Salmon', JenisMenu::ALA_CARTE, '100000.00', [[$salmon, '100.000', '100.00']]);
    $tanpaMutasi = Sale::factory()->create([
        'tgl' => '2026-12-22',
        'status' => StatusSale::SELESAI,
        'id_user' => $sales->id_user,
        'subtotal' => '100000.00',
        'pb1' => '10000.00',
        'total' => '110000.00',
    ]);
    SaleItem::create([
        'id_sale' => $tanpaMutasi->id_sale,
        'id_menu' => $menu->id_menu,
        'qty' => '1.000',
        'harga' => '100000.00',
        'hpp' => '40000.00',
    ]);

    expect(fn () => $service->voidPenuh($tanpaMutasi, 'Data lama tanpa mutasi', $sales))
        ->toThrow(DomainException::class, 'Mutasi stok asli penjualan tidak ditemukan');

    expect(SaleReturn::query()->count())->toBe(0);
    expect(SaleReturnItem::query()->count())->toBe(0);
    expect(StockMovement::query()->count())->toBe(0);
});

it('membatasi halaman koreksi penjualan dan menjalankan void lewat layar Livewire', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-22 10:00:00'));

    $sales = buatPengguna(Peran::SALES);
    $manajer = buatPengguna(Peran::MANAJER_AKUNTANSI);
    $inventoryUser = buatPengguna(Peran::INVENTORY);
    $finance = buatPengguna(Peran::FINANCE);
    $purchasing = buatPengguna(Peran::PURCHASING);

    $this->actingAs($sales);
    [$kitchen, $salmon, $batchA, $batchB, $menu, $sale] = kpSkenarioSalmon($sales);

    $this->actingAs($sales)->get('/penjualan/koreksi')
        ->assertOk()
        ->assertSee('Koreksi Penjualan')
        ->assertSee($sale->no_sale)
        ->assertDontSee('Rp40.400');

    foreach ([$inventoryUser, $finance, $purchasing] as $pengguna) {
        $this->actingAs($pengguna)->get('/penjualan/koreksi')->assertForbidden();
    }

    $this->actingAs($manajer)->get('/penjualan/koreksi')->assertOk();
    $this->actingAs($manajer)->get('/penjualan')->assertForbidden();

    $this->actingAs($sales);
    Livewire::actingAs($sales)->test(KoreksiPenjualan::class)
        ->assertSee('Koreksi Penjualan')
        ->assertSee($sale->no_sale)
        ->call('bukaKoreksi', $sale->id_sale)
        ->assertHasNoErrors()
        ->assertSee('Retur Sebagian')
        ->assertSee('Void Penuh')
        ->call('pilihJenis', 'VOID')
        ->set('alasan', 'Pelanggan membatalkan pesanan')
        ->call('simpanVoid')
        ->assertHasNoErrors()
        ->assertSee('VD-0001')
        ->assertSee('Pelanggan membatalkan pesanan')
        ->assertSee('Sudah void');

    expect(SaleReturn::query()->count())->toBe(1);
    $retur = SaleReturn::query()->firstOrFail();
    expect($retur->jenis)->toBe(JenisKoreksiSale::VOID);
    expect((int) $retur->id_user)->toBe($sales->id_user);
    expect(bccomp((string) $retur->total, '1100000', 2))->toBe(0);

    $inventory = app(InventoryService::class);
    expect(bccomp($inventory->saldoBatch($kitchen->id_warehouse, $batchA->id_batch), '0.060', 3))->toBe(0);
    expect(bccomp($inventory->saldoBatch($kitchen->id_warehouse, $batchB->id_batch), '0.500', 3))->toBe(0);

    Livewire::actingAs($sales)->test(KoreksiPenjualan::class)
        ->call('bukaKoreksi', $sale->id_sale)
        ->assertHasErrors('koreksi');
});

it('mengizinkan Manajer Accounting membuka koreksi tanggal lama lewat layar dan menolak Sales', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-22 10:00:00'));

    $sales = buatPengguna(Peran::SALES);
    $manajer = buatPengguna(Peran::MANAJER_AKUNTANSI);
    $this->actingAs($sales);
    [$kitchen, $salmon, $batchA, $batchB, $menu, $sale] = kpSkenarioSalmon($sales);

    $this->travelTo(CarbonImmutable::parse('2026-12-23 10:00:00'));

    $this->actingAs($sales)->get('/penjualan/koreksi')
        ->assertOk()
        ->assertSee('Hanya hari ini / Manajer');

    Livewire::actingAs($sales)->test(KoreksiPenjualan::class)
        ->call('bukaKoreksi', $sale->id_sale)
        ->assertForbidden();

    $this->actingAs($manajer)->get('/penjualan/koreksi')->assertOk()->assertSee('Koreksi');

    Livewire::actingAs($manajer)->test(KoreksiPenjualan::class)
        ->set('dari', '2026-12-01')
        ->set('sampai', '2026-12-31')
        ->call('bukaKoreksi', $sale->id_sale)
        ->assertHasNoErrors()
        ->assertSee('Koreksi '.$sale->no_sale)
        ->assertDontSee('Rp40.400')
        ->call('pilihJenis', 'RETUR')
        ->set('qtyRetur.'.$sale->items()->firstOrFail()->id_sale_item, '0.5')
        ->set('alasan', 'Retur setengah porsi oleh manajer')
        ->call('simpanRetur')
        ->assertHasNoErrors()
        ->assertSee('RT-0001');

    expect(SaleReturn::query()->count())->toBe(1);
    $retur = SaleReturn::query()->firstOrFail();
    expect($retur->jenis)->toBe(JenisKoreksiSale::RETUR);
    expect($retur->tgl->toDateString())->toBe('2026-12-23');
    expect((int) $retur->id_user)->toBe($manajer->id_user);
    expect(bccomp((string) $retur->total, '550000', 2))->toBe(0);

    Livewire::actingAs($manajer)->test(KoreksiPenjualan::class)
        ->call('bukaKoreksi', $sale->id_sale)
        ->set('alasan', '')
        ->call('simpanRetur')
        ->assertHasErrors('alasan');
});
