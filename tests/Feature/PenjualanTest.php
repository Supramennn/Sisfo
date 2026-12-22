<?php

use App\Enums\AksiAudit;
use App\Enums\ItemKategori;
use App\Enums\JenisMenu;
use App\Enums\MetodeBayar;
use App\Enums\Peran;
use App\Enums\PeriodeStatus;
use App\Enums\StatusSale;
use App\Enums\TipeMutasi;
use App\Enums\WarehouseTipe;
use App\Livewire\Penjualan\PenjualanManager;
use App\Models\AuditLog;
use App\Models\Item;
use App\Models\Menu;
use App\Models\Period;
use App\Models\Recipe;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\StockMovement;
use App\Models\Warehouse;
use App\Services\InventoryService;
use App\Services\SalesService;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Livewire\Livewire;

afterEach(function () {
    Carbon::setTestNow();
});

function siapkanMenuPenjualan(
    string $nama,
    JenisMenu $jenis,
    string $hargaJual,
    Item $item,
    string $qtyBersih,
    string $yield = '100.00',
): Menu {
    $menu = Menu::factory()->create([
        'nama' => $nama,
        'jenis' => $jenis,
        'harga_jual' => $hargaJual,
        'aktif' => true,
    ]);

    Recipe::factory()->create([
        'id_menu' => $menu->id_menu,
        'id_item' => $item->id_item,
        'qty_bersih' => $qtyBersih,
        'yield_persen' => $yield,
    ]);

    return $menu;
}

function siapkanSalmonPenjualan(): Item
{
    return Item::factory()->create([
        'kode' => 'SJ-SLM-01',
        'nama' => 'Salmon Norwegia',
        'kategori' => ItemKategori::SEAFOOD,
        'satuan_beli' => 'kg',
        'satuan_pakai' => 'g',
        'konversi' => '1000.000',
        'harga_beli_terakhir' => '400000.00',
    ]);
}

it('mencatat penjualan, memotong stok FEFO di kitchen, dan menyimpan HPP aktual', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-22 10:00:00'));

    $sales = buatPengguna(Peran::SALES);
    $this->actingAs($sales);

    $kitchen = Warehouse::factory()->create(['nama' => 'Kitchen', 'tipe' => WarehouseTipe::KITCHEN]);
    $bar = Warehouse::factory()->create(['nama' => 'Bar', 'tipe' => WarehouseTipe::BAR]);
    $salmon = siapkanSalmonPenjualan();

    $batchAwal = buatBatchStok($salmon, $kitchen, '0.060', '400000.00', '2026-12-23', 'SAL-AWAL');
    $batchAkhir = buatBatchStok($salmon, $kitchen, '0.500', '420000.00', '2026-12-27', 'SAL-AKHIR');
    $batchBar = buatBatchStok($salmon, $bar, '0.500', '999000.00', '2026-12-23', 'SAL-BAR');

    $menu = siapkanMenuPenjualan('Nigiri Salmon', JenisMenu::ALA_CARTE, '1000000.00', $salmon, '100.000');

    $service = app(SalesService::class);
    $sale = $service->catat([
        'tgl' => '2026-12-22',
        'id_user' => $sales->id_user,
        'metode_bayar' => MetodeBayar::TUNAI->value,
        'items' => [['id_menu' => $menu->id_menu, 'qty' => '1']],
    ]);

    expect($sale->no_sale)->toBe('SL-0001');
    expect($sale->status)->toBe(StatusSale::SELESAI);
    expect($sale->metode_bayar)->toBe(MetodeBayar::TUNAI);
    expect(bccomp((string) $sale->subtotal, '1000000', 2))->toBe(0);
    expect(bccomp((string) $sale->pb1, '100000', 2))->toBe(0);
    expect(bccomp((string) $sale->total, '1100000', 2))->toBe(0);

    $itemSale = $sale->items()->firstOrFail();
    expect(bccomp((string) $itemSale->qty, '1', 3))->toBe(0);
    expect(bccomp((string) $itemSale->harga, '1000000', 2))->toBe(0);
    expect(bccomp((string) $itemSale->hpp, '40800', 2))->toBe(0);

    $inventory = app(InventoryService::class);
    expect(bccomp($inventory->saldoBatch($kitchen->id_warehouse, $batchAwal->id_batch), '0', 3))->toBe(0);
    expect(bccomp($inventory->saldoBatch($kitchen->id_warehouse, $batchAkhir->id_batch), '0.460', 3))->toBe(0);
    expect(bccomp($inventory->saldoBatch($bar->id_warehouse, $batchBar->id_batch), '0.500', 3))->toBe(0);

    $movements = StockMovement::query()
        ->where('tipe_mutasi', TipeMutasi::SALE->value)
        ->orderBy('id_mutasi')
        ->get();

    expect($movements)->toHaveCount(2);
    expect($movements[0]->id_batch)->toBe($batchAwal->id_batch);
    expect(bccomp((string) $movements[0]->qty, '-0.060', 3))->toBe(0);
    expect(bccomp((string) $movements[0]->nilai, '-24000', 2))->toBe(0);
    expect($movements[0]->ref_tipe)->toBe('SALE');
    expect((int) $movements[0]->ref_id)->toBe($sale->id_sale);
    expect($movements[1]->id_batch)->toBe($batchAkhir->id_batch);
    expect(bccomp((string) $movements[1]->qty, '-0.040', 3))->toBe(0);
    expect(bccomp((string) $movements[1]->nilai, '-16800', 2))->toBe(0);

    expect(bccomp($service->hppPeriode(12, 2026), '40800', 2))->toBe(0);
    expect(bccomp($service->hppPeriode(11, 2026), '0', 2))->toBe(0);

    $perMenu = $service->hppPerMenu('2026-12-01', '2026-12-31');
    expect($perMenu)->toHaveCount(1);
    expect($perMenu[0]['nama'])->toBe('Nigiri Salmon');
    expect(bccomp($perMenu[0]['hpp'], '40800', 2))->toBe(0);
});

it('memotong stok penjualan minuman dari warehouse bar', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-22 10:00:00'));

    $sales = buatPengguna(Peran::SALES);
    $this->actingAs($sales);

    $kitchen = Warehouse::factory()->create(['nama' => 'Kitchen', 'tipe' => WarehouseTipe::KITCHEN]);
    $bar = Warehouse::factory()->create(['nama' => 'Bar', 'tipe' => WarehouseTipe::BAR]);
    $ocha = Item::factory()->create([
        'kode' => 'MN-OCH-01',
        'nama' => 'Ocha',
        'kategori' => ItemKategori::MINUMAN,
        'satuan_beli' => 'botol',
        'satuan_pakai' => 'ml',
        'konversi' => '1000.000',
        'harga_beli_terakhir' => '60000.00',
    ]);

    $batchBar = buatBatchStok($ocha, $bar, '1.000', '60000.00', '2027-01-31', 'OCH-BAR');
    $batchKitchen = buatBatchStok($ocha, $kitchen, '1.000', '60000.00', '2027-01-31', 'OCH-KIT');
    $menu = siapkanMenuPenjualan('Ocha', JenisMenu::MINUMAN, '35000.00', $ocha, '150.000');

    $sale = app(SalesService::class)->catat([
        'tgl' => '2026-12-22',
        'id_user' => $sales->id_user,
        'metode_bayar' => MetodeBayar::QRIS->value,
        'items' => [['id_menu' => $menu->id_menu, 'qty' => '1']],
    ]);

    expect($sale->status)->toBe(StatusSale::SELESAI);
    expect(bccomp((string) $sale->subtotal, '35000', 2))->toBe(0);
    expect(bccomp((string) $sale->pb1, '3500', 2))->toBe(0);
    expect(bccomp((string) $sale->total, '38500', 2))->toBe(0);
    expect(bccomp((string) $sale->items()->firstOrFail()->hpp, '9000', 2))->toBe(0);

    $inventory = app(InventoryService::class);
    expect(bccomp($inventory->saldoBatch($bar->id_warehouse, $batchBar->id_batch), '0.850', 3))->toBe(0);
    expect(bccomp($inventory->saldoBatch($kitchen->id_warehouse, $batchKitchen->id_batch), '1', 3))->toBe(0);
});

it('menahan penjualan saat stok kurang lalu menyetujui atau menolak lewat Inventory', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-22 10:00:00'));

    $sales = buatPengguna(Peran::SALES);
    $inventoryUser = buatPengguna(Peran::INVENTORY);
    $kitchen = Warehouse::factory()->create(['nama' => 'Kitchen', 'tipe' => WarehouseTipe::KITCHEN]);
    $salmon = siapkanSalmonPenjualan();
    $batchAwal = buatBatchStok($salmon, $kitchen, '0.040', '400000.00', '2026-12-25', 'SAL-AWAL');
    $menu = siapkanMenuPenjualan('Nigiri Salmon', JenisMenu::ALA_CARTE, '45000.00', $salmon, '100.000');

    $this->actingAs($sales);
    $service = app(SalesService::class);
    $sale = $service->catat([
        'tgl' => '2026-12-22',
        'id_user' => $sales->id_user,
        'metode_bayar' => MetodeBayar::TUNAI->value,
        'items' => [['id_menu' => $menu->id_menu, 'qty' => '1']],
    ]);

    expect($sale->status)->toBe(StatusSale::MENUNGGU_STOK);
    expect(StockMovement::query()->count())->toBe(0);
    expect(bccomp((string) $sale->items()->firstOrFail()->hpp, '0', 2))->toBe(0);

    $inventory = app(InventoryService::class);
    expect(bccomp($inventory->saldoBatch($kitchen->id_warehouse, $batchAwal->id_batch), '0.040', 3))->toBe(0);

    expect(fn () => $service->setujuiStok($sale, $sales))
        ->toThrow(AuthorizationException::class);

    Livewire::actingAs($sales)->test(PenjualanManager::class)
        ->assertSee('Menunggu persetujuan stok')
        ->call('setujui', $sale->id_sale)
        ->assertForbidden();

    $batchBaru = buatBatchStok($salmon, $kitchen, '0.200', '410000.00', '2026-12-26', 'SAL-BARU');

    $this->actingAs($inventoryUser);
    Livewire::actingAs($inventoryUser)->test(PenjualanManager::class)
        ->assertSee('Menunggu persetujuan stok')
        ->assertSee($sale->no_sale)
        ->call('setujui', $sale->id_sale)
        ->assertHasNoErrors();

    $sale->refresh();
    expect($sale->status)->toBe(StatusSale::SELESAI);
    expect(bccomp((string) $sale->items()->firstOrFail()->hpp, '40600', 2))->toBe(0);
    expect(bccomp($inventory->saldoBatch($kitchen->id_warehouse, $batchAwal->id_batch), '0', 3))->toBe(0);
    expect(bccomp($inventory->saldoBatch($kitchen->id_warehouse, $batchBaru->id_batch), '0.140', 3))->toBe(0);

    $logApproval = AuditLog::query()
        ->where('tabel', 'sales')
        ->where('id_record', $sale->id_sale)
        ->where('aksi', AksiAudit::UPDATE->value)
        ->get()
        ->first(fn (AuditLog $log) => ($log->nilai_baru['status'] ?? null) === StatusSale::SELESAI->value);

    expect($logApproval)->not->toBeNull();
    expect((int) $logApproval->id_user)->toBe($inventoryUser->id_user);

    $this->actingAs($sales);
    $saleDitolak = $service->catat([
        'tgl' => '2026-12-22',
        'id_user' => $sales->id_user,
        'metode_bayar' => MetodeBayar::KARTU->value,
        'items' => [['id_menu' => $menu->id_menu, 'qty' => '2']],
    ]);

    expect($saleDitolak->status)->toBe(StatusSale::MENUNGGU_STOK);
    $jumlahMutasi = StockMovement::query()->count();

    Livewire::actingAs($inventoryUser)->test(PenjualanManager::class)
        ->call('tolak', $saleDitolak->id_sale)
        ->assertHasNoErrors();

    expect($saleDitolak->fresh()->status)->toBe(StatusSale::BATAL);
    expect(StockMovement::query()->count())->toBe($jumlahMutasi);
    expect(bccomp($inventory->saldoBatch($kitchen->id_warehouse, $batchBaru->id_batch), '0.140', 3))->toBe(0);

    $this->actingAs($inventoryUser);
    expect(fn () => $service->setujuiStok($saleDitolak->fresh(), $inventoryUser))
        ->toThrow(DomainException::class);
});

it('tidak mengalokasikan batch kedaluwarsa saat penjualan', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-22 10:00:00'));

    $sales = buatPengguna(Peran::SALES);
    $inventoryUser = buatPengguna(Peran::INVENTORY);
    $kitchen = Warehouse::factory()->create(['nama' => 'Kitchen', 'tipe' => WarehouseTipe::KITCHEN]);
    $salmon = siapkanSalmonPenjualan();

    $batchKedaluwarsa = buatBatchStok($salmon, $kitchen, '1.000', '400000.00', '2026-12-21', 'SAL-EXP');
    $batchAktif = buatBatchStok($salmon, $kitchen, '0.050', '410000.00', '2026-12-25', 'SAL-OK');
    $menu = siapkanMenuPenjualan('Nigiri Salmon', JenisMenu::ALA_CARTE, '45000.00', $salmon, '100.000');

    $this->actingAs($sales);
    $service = app(SalesService::class);
    $items = [['id_menu' => $menu->id_menu, 'qty' => '1']];

    $kurang = $service->kekuranganStok($items, CarbonImmutable::parse('2026-12-22'));
    expect($kurang)->toHaveCount(1);
    expect(bccomp($kurang[0]['tersedia'], '0.050', 3))->toBe(0);

    $sale = $service->catat([
        'tgl' => '2026-12-22',
        'id_user' => $sales->id_user,
        'metode_bayar' => MetodeBayar::TUNAI->value,
        'items' => $items,
    ]);

    expect($sale->status)->toBe(StatusSale::MENUNGGU_STOK);

    $inventory = app(InventoryService::class);
    expect(bccomp($inventory->saldoBatch($kitchen->id_warehouse, $batchKedaluwarsa->id_batch), '1', 3))->toBe(0);
    expect(bccomp($inventory->saldoBatch($kitchen->id_warehouse, $batchAktif->id_batch), '0.050', 3))->toBe(0);
    expect(StockMovement::query()->count())->toBe(0);

    buatBatchStok($salmon, $kitchen, '0.100', '410000.00', '2026-12-27', 'SAL-OK-2');

    $this->actingAs($inventoryUser);
    $service->setujuiStok($sale->fresh(), $inventoryUser);

    expect($sale->fresh()->status)->toBe(StatusSale::SELESAI);
    expect(bccomp($inventory->saldoBatch($kitchen->id_warehouse, $batchKedaluwarsa->id_batch), '1', 3))->toBe(0);
    expect(bccomp((string) $sale->fresh()->items()->firstOrFail()->hpp, '41000', 2))->toBe(0);

    $batchTerpakai = StockMovement::query()
        ->where('ref_tipe', 'SALE')
        ->where('ref_id', $sale->id_sale)
        ->pluck('id_batch')
        ->all();

    expect($batchTerpakai)->not->toContain($batchKedaluwarsa->id_batch);
});

it('menolak penjualan di periode tutup tanpa mengubah stok', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-22 10:00:00'));

    $sales = buatPengguna(Peran::SALES);
    $this->actingAs($sales);

    Period::factory()->create([
        'bulan' => 12,
        'tahun' => 2026,
        'status' => PeriodeStatus::TUTUP,
    ]);

    $kitchen = Warehouse::factory()->create(['nama' => 'Kitchen', 'tipe' => WarehouseTipe::KITCHEN]);
    $salmon = siapkanSalmonPenjualan();
    $batch = buatBatchStok($salmon, $kitchen, '0.500', '400000.00', '2026-12-25', 'SAL-01');
    $menu = siapkanMenuPenjualan('Nigiri Salmon', JenisMenu::ALA_CARTE, '45000.00', $salmon, '100.000');

    $service = app(SalesService::class);

    expect(fn () => $service->catat([
        'tgl' => '2026-12-22',
        'id_user' => $sales->id_user,
        'metode_bayar' => MetodeBayar::TUNAI->value,
        'items' => [['id_menu' => $menu->id_menu, 'qty' => '1']],
    ]))->toThrow(DomainException::class, 'sudah ditutup');

    expect(Sale::query()->count())->toBe(0);
    expect(StockMovement::query()->count())->toBe(0);
    expect(bccomp(app(InventoryService::class)->saldoBatch($kitchen->id_warehouse, $batch->id_batch), '0.500', 3))->toBe(0);

    Livewire::actingAs($sales)->test(PenjualanManager::class)
        ->call('tambahMenu', $menu->id_menu)
        ->set('tgl', '2026-12-22')
        ->call('simpan')
        ->assertHasErrors('penjualan')
        ->assertSee('sudah ditutup');

    expect(Sale::query()->count())->toBe(0);
});

it('menolak hapus atau ubah penjualan terposting dan rollback total saat posting gagal', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-22 10:00:00'));

    $sales = buatPengguna(Peran::SALES);
    $this->actingAs($sales);

    $kitchen = Warehouse::factory()->create(['nama' => 'Kitchen', 'tipe' => WarehouseTipe::KITCHEN]);
    $salmon = siapkanSalmonPenjualan();
    $batchAwal = buatBatchStok($salmon, $kitchen, '0.060', '400000.00', '2026-12-23', 'SAL-AWAL');
    $batchKedua = buatBatchStok($salmon, $kitchen, '0.100', '410000.00', '2026-12-24', 'SAL-KEDUA');
    $menu = siapkanMenuPenjualan('Nigiri Salmon', JenisMenu::ALA_CARTE, '45000.00', $salmon, '100.000');

    $service = app(SalesService::class);
    $sale = $service->catat([
        'tgl' => '2026-12-22',
        'id_user' => $sales->id_user,
        'metode_bayar' => MetodeBayar::TUNAI->value,
        'items' => [['id_menu' => $menu->id_menu, 'qty' => '1']],
    ]);

    expect(fn () => $sale->delete())->toThrow(LogicException::class);
    expect(fn () => $sale->update(['status' => StatusSale::BATAL->value]))->toThrow(LogicException::class);

    $batchCadangan = buatBatchStok($salmon, $kitchen, '0.200', '415000.00', '2026-12-28', 'SAL-CADANGAN');

    $baselineSale = Sale::query()->count();
    $baselineItem = SaleItem::query()->count();
    $baselineMutasi = StockMovement::query()->count();
    $baselineAudit = AuditLog::query()->count();

    $inventory = app(InventoryService::class);
    $saldoBatchKedua = $inventory->saldoBatch($kitchen->id_warehouse, $batchKedua->id_batch);
    $saldoCadangan = $inventory->saldoBatch($kitchen->id_warehouse, $batchCadangan->id_batch);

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
                throw new RuntimeException('Gagal di tengah posting.');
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

    expect(fn () => app(SalesService::class)->catat([
        'tgl' => '2026-12-22',
        'id_user' => $sales->id_user,
        'metode_bayar' => MetodeBayar::TUNAI->value,
        'items' => [['id_menu' => $menu->id_menu, 'qty' => '1']],
    ]))->toThrow(RuntimeException::class, 'Gagal di tengah posting.');

    expect(Sale::query()->count())->toBe($baselineSale);
    expect(SaleItem::query()->count())->toBe($baselineItem);
    expect(StockMovement::query()->count())->toBe($baselineMutasi);
    expect(AuditLog::query()->count())->toBe($baselineAudit);
    expect(bccomp($inventory->saldoBatch($kitchen->id_warehouse, $batchAwal->id_batch), '0', 3))->toBe(0);
    expect(bccomp($inventory->saldoBatch($kitchen->id_warehouse, $batchKedua->id_batch), $saldoBatchKedua, 3))->toBe(0);
    expect(bccomp($inventory->saldoBatch($kitchen->id_warehouse, $batchCadangan->id_batch), $saldoCadangan, 3))->toBe(0);
});

it('mencatat penjualan lewat layar Sales dengan keranjang, PB1, dan bukti', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-22 10:00:00'));

    $sales = buatPengguna(Peran::SALES);
    $kitchen = Warehouse::factory()->create(['nama' => 'Kitchen', 'tipe' => WarehouseTipe::KITCHEN]);
    $salmon = siapkanSalmonPenjualan();
    buatBatchStok($salmon, $kitchen, '0.500', '400000.00', '2026-12-25', 'SAL-01');
    $menu = siapkanMenuPenjualan('Nigiri Salmon', JenisMenu::ALA_CARTE, '1000000.00', $salmon, '100.000');

    Livewire::actingAs($sales)->test(PenjualanManager::class)
        ->assertSee('Penjualan')
        ->assertSee('Nigiri Salmon')
        ->assertSee('Rp1.000.000')
        ->call('tambahMenu', $menu->id_menu)
        ->assertSee('PB1 10%')
        ->assertSee('Rp1.100.000')
        ->assertDontSee('Rp40.000')
        ->set('tgl', '2026-12-22')
        ->set('metode_bayar', MetodeBayar::TUNAI->value)
        ->call('simpan')
        ->assertHasNoErrors()
        ->assertSee('Bukti Penjualan')
        ->assertSee('SL-0001')
        ->assertSee('Rp1.100.000');

    $sale = Sale::query()->firstOrFail();
    expect($sale->status)->toBe(StatusSale::SELESAI);
    expect(bccomp((string) $sale->total, '1100000', 2))->toBe(0);
    expect(bccomp((string) $sale->items()->firstOrFail()->hpp, '40000', 2))->toBe(0);
});

it('menampilkan banner stok kurang dan menyimpan penjualan menunggu stok lewat layar', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-22 10:00:00'));

    $sales = buatPengguna(Peran::SALES);
    $kitchen = Warehouse::factory()->create(['nama' => 'Kitchen', 'tipe' => WarehouseTipe::KITCHEN]);
    $salmon = siapkanSalmonPenjualan();
    $menu = siapkanMenuPenjualan('Nigiri Salmon', JenisMenu::ALA_CARTE, '45000.00', $salmon, '100.000');

    Livewire::actingAs($sales)->test(PenjualanManager::class)
        ->call('tambahMenu', $menu->id_menu)
        ->assertSee('Stok bahan kurang')
        ->assertSee('Salmon Norwegia di Kitchen')
        ->call('simpan')
        ->assertHasNoErrors()
        ->assertSee('menunggu persetujuan');

    $sale = Sale::query()->firstOrFail();
    expect($sale->status)->toBe(StatusSale::MENUNGGU_STOK);
    expect(StockMovement::query()->count())->toBe(0);
    expect(bccomp(app(InventoryService::class)->stokTersedia($kitchen->id_warehouse, $salmon->id_item, CarbonImmutable::parse('2026-12-22')), '0', 3))->toBe(0);
});
