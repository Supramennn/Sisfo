<?php

use App\Enums\ItemKategori;
use App\Enums\JenisWaste;
use App\Enums\Peran;
use App\Enums\PeriodeStatus;
use App\Enums\StatusOpname;
use App\Enums\StatusTransfer;
use App\Enums\TipeMutasi;
use App\Livewire\Stok\OpnameManager;
use App\Livewire\Stok\StockList;
use App\Livewire\Stok\TransferManager;
use App\Livewire\Stok\WasteManager;
use App\Models\Item;
use App\Models\Opname;
use App\Models\Period;
use App\Models\StockMovement;
use App\Models\Transfer;
use App\Models\Warehouse;
use App\Models\Waste;
use App\Services\InventoryService;
use App\Services\OpnameService;
use App\Services\TransferService;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

afterEach(function () {
    Carbon::setTestNow();
});

it('menampilkan stok per batch, peringatan, filter, dan kartu stok', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-22 10:00:00'));

    $inventory = buatPengguna(Peran::INVENTORY);
    $salmon = Item::factory()->create([
        'kode' => 'SJ-SLM-01',
        'nama' => 'Salmon Norwegia',
        'kategori' => ItemKategori::SEAFOOD,
        'satuan_beli' => 'kg',
        'satuan_pakai' => 'g',
        'konversi' => '1000.000',
        'stok_min' => '2000.000',
    ]);
    $beras = Item::factory()->create([
        'kode' => 'KR-BRS-01',
        'nama' => 'Beras Sushi',
        'kategori' => ItemKategori::KERING,
        'satuan_beli' => 'kg',
        'satuan_pakai' => 'g',
        'konversi' => '1000.000',
        'stok_min' => '1000.000',
    ]);

    $chiller = Warehouse::factory()->create(['nama' => 'Chiller Seafood']);
    $gudang = Warehouse::factory()->create(['nama' => 'Gudang Kering']);

    $batchSalmon = buatBatchStok($salmon, $chiller, '1.000', '400000.00', '2026-12-23', 'SAL-BESOK');
    buatBatchStok($beras, $gudang, '5.000', '100000.00', '2027-01-31', 'BERAS-01');

    app(InventoryService::class)->catatMutasi(
        '2026-12-22',
        $salmon->id_item,
        $batchSalmon->id_batch,
        $chiller->id_warehouse,
        TipeMutasi::GR,
        '1.000',
        '400000.00',
        'GR',
        1,
    );

    $layar = Livewire::actingAs($inventory)->test(StockList::class)
        ->assertSee('Stok per batch')
        ->assertSee('Salmon Norwegia')
        ->assertSee('SAL-BESOK')
        ->assertSee('Segera kedaluwarsa dan kedaluwarsa')
        ->assertSee('Stok di bawah minimum')
        ->assertSee('Di bawah minimum')
        ->set('id_warehouse', (string) $chiller->id_warehouse)
        ->assertSee('SAL-BESOK')
        ->assertDontSee('BERAS-01')
        ->set('id_warehouse', '')
        ->set('kategori', ItemKategori::KERING->value)
        ->assertSee('BERAS-01')
        ->assertDontSee('SAL-BESOK')
        ->call('resetFilter')
        ->call('setTab', 'kartu')
        ->set('id_item_kartu', (string) $salmon->id_item)
        ->assertSee('Kartu stok Salmon Norwegia')
        ->assertSee('Penerimaan')
        ->assertSee('GR #1');
});

it('membuat draf transfer lewat layar dengan stok asal, mengirim, dan mengonfirmasi qty terima', function () {
    $inventory = buatPengguna(Peran::INVENTORY);
    $item = Item::factory()->create(['nama' => 'Salmon Norwegia', 'satuan_beli' => 'kg']);
    $asal = Warehouse::factory()->create(['nama' => 'Chiller Seafood']);
    $tujuan = Warehouse::factory()->create(['nama' => 'Kitchen Line']);

    $batch = buatBatchStok(
        $item,
        $asal,
        '2.000',
        '400000.00',
        CarbonImmutable::now()->addDays(3)->toDateString(),
        'SAL-01',
    );

    $layar = Livewire::actingAs($inventory)->test(TransferManager::class)
        ->assertSee('Transfer Stok')
        ->call('bukaForm')
        ->assertSee('Buat Transfer Baru')
        ->set('wh_asal', (string) $asal->id_warehouse)
        ->set('wh_tujuan', (string) $tujuan->id_warehouse)
        ->set('lines.0.id_item', (string) $item->id_item)
        ->assertSee('Stok asal tersedia')
        ->assertSee('2 kg')
        ->set('lines.0.qty', '1.5')
        ->call('simpan')
        ->assertHasNoErrors()
        ->assertSee('TRF-0001');

    $transfer = Transfer::query()->firstOrFail();
    expect($transfer->status)->toBe(StatusTransfer::DRAFT);
    $baris = $transfer->items()->firstOrFail();
    expect(bccomp((string) $baris->qty_kirim, '1.5', 3))->toBe(0);

    $layar->call('kirim', $transfer->id_transfer)
        ->assertHasNoErrors()
        ->assertSee('Dikirim')
        ->call('bukaDetail', $transfer->id_transfer)
        ->assertSee('Konfirmasi Penerimaan')
        ->assertSee('SAL-01')
        ->set("konfirmasiQty.{$baris->id_trf_item}", '1')
        ->assertSee('alasan wajib diisi')
        ->call('konfirmasi')
        ->assertHasErrors('konfirmasi');

    expect($transfer->fresh()->status)->toBe(StatusTransfer::DIKIRIM);

    $layar->set("konfirmasiAlasan.{$baris->id_trf_item}", 'Tumpah di perjalanan')
        ->call('konfirmasi')
        ->assertHasNoErrors();

    $inventoryService = app(InventoryService::class);
    expect($transfer->fresh()->status)->toBe(StatusTransfer::SELESAI);
    expect(bccomp($inventoryService->saldoBatch($asal->id_warehouse, $batch->id_batch), '0.5', 3))->toBe(0);
    expect(bccomp($inventoryService->saldoBatch($tujuan->id_warehouse, $batch->id_batch), '1', 3))->toBe(0);
});

it('menolak transfer melebihi stok lewat layar dan membatalkan draf', function () {
    $inventory = buatPengguna(Peran::INVENTORY);
    $item = Item::factory()->create(['nama' => 'Hamachi', 'satuan_beli' => 'kg']);
    $asal = Warehouse::factory()->create(['nama' => 'Chiller Seafood']);
    $tujuan = Warehouse::factory()->create(['nama' => 'Kitchen Line']);
    buatBatchStok($item, $asal, '1.000', '520000.00');

    Livewire::actingAs($inventory)->test(TransferManager::class)
        ->call('bukaForm')
        ->set('wh_asal', (string) $asal->id_warehouse)
        ->set('wh_tujuan', (string) $tujuan->id_warehouse)
        ->set('lines.0.id_item', (string) $item->id_item)
        ->assertSee('1 kg')
        ->set('lines.0.qty', '2')
        ->call('simpan')
        ->assertHasErrors('transfer')
        ->assertSee('tidak cukup');

    expect(Transfer::query()->count())->toBe(0);

    $this->actingAs($inventory);
    $draft = app(TransferService::class)->simpanDraft([
        'wh_asal' => $asal->id_warehouse,
        'wh_tujuan' => $tujuan->id_warehouse,
        'tgl' => now()->toDateString(),
        'items' => [['id_item' => $item->id_item, 'qty' => '1']],
    ]);

    Livewire::actingAs($inventory)->test(TransferManager::class)
        ->call('batalkan', $draft->id_transfer)
        ->assertHasNoErrors();

    expect($draft->fresh()->status)->toBe(StatusTransfer::BATAL);
});

it('mencatat waste lewat layar dan menampilkan estimasi nilai kerugian', function () {
    $inventory = buatPengguna(Peran::INVENTORY);
    $item = Item::factory()->create(['nama' => 'Salmon Norwegia', 'satuan_beli' => 'kg']);
    $warehouse = Warehouse::factory()->create(['nama' => 'Chiller Seafood']);
    $batch = buatBatchStok($item, $warehouse, '5.000', '400000.00', null, 'SAL-01');

    $layar = Livewire::actingAs($inventory)->test(WasteManager::class)
        ->assertSee('Waste dan Trimming')
        ->call('bukaForm')
        ->assertSee('Catat Waste')
        ->set('id_warehouse', (string) $warehouse->id_warehouse)
        ->assertSee('SAL-01')
        ->set('id_batch', (string) $batch->id_batch)
        ->set('jenis', JenisWaste::TRIMMING->value)
        ->set('qty', '1.5')
        ->assertSee('Rp600.000')
        ->set('catatan', 'Sisa trimming fillet')
        ->call('simpan')
        ->assertHasNoErrors();

    expect(Waste::query()->count())->toBe(1);
    expect(bccomp(app(InventoryService::class)->saldoBatch($warehouse->id_warehouse, $batch->id_batch), '3.5', 3))->toBe(0);

    Livewire::actingAs($inventory)->test(WasteManager::class)
        ->assertSee('Rp600.000')
        ->assertSee('Sisa trimming fillet')
        ->assertSee('Trimming');
});

it('memvalidasi waste di layar dan menolak qty yang melebihi saldo batch', function () {
    $inventory = buatPengguna(Peran::INVENTORY);
    $item = Item::factory()->create(['satuan_beli' => 'kg']);
    $warehouse = Warehouse::factory()->create();
    $batch = buatBatchStok($item, $warehouse, '2.000', '400000.00', null, 'TUN-01');

    Livewire::actingAs($inventory)->test(WasteManager::class)
        ->call('bukaForm')
        ->set('id_warehouse', (string) $warehouse->id_warehouse)
        ->set('id_batch', (string) $batch->id_batch)
        ->set('jenis', JenisWaste::RUSAK->value)
        ->set('qty', '1')
        ->call('simpan')
        ->assertHasErrors('catatan');

    Livewire::actingAs($inventory)->test(WasteManager::class)
        ->call('bukaForm')
        ->set('id_warehouse', (string) $warehouse->id_warehouse)
        ->set('id_batch', (string) $batch->id_batch)
        ->set('jenis', JenisWaste::RUSAK->value)
        ->set('qty', '10')
        ->set('catatan', 'Rusak di chiller')
        ->call('simpan')
        ->assertHasErrors('waste')
        ->assertSee('tidak cukup');

    expect(Waste::query()->count())->toBe(0);
    expect(bccomp(app(InventoryService::class)->saldoBatch($warehouse->id_warehouse, $batch->id_batch), '2', 3))->toBe(0);
});

it('mengisi opname lewat layar, menampilkan selisih langsung, dan auto-posting bila dalam toleransi', function () {
    $inventory = buatPengguna(Peran::INVENTORY);
    $item = Item::factory()->create([
        'nama' => 'Salmon Norwegia',
        'satuan_beli' => 'kg',
        'satuan_pakai' => 'g',
        'konversi' => '1000.000',
        'stok_min' => '2000.000',
    ]);
    $warehouse = Warehouse::factory()->create(['nama' => 'Chiller Seafood']);
    $batch = buatBatchStok($item, $warehouse, '100.000', '400000.00');

    $layar = Livewire::actingAs($inventory)->test(OpnameManager::class)
        ->assertSee('Opname')
        ->call('bukaForm')
        ->assertSee('Mulai Sesi Opname')
        ->set('id_warehouse', (string) $warehouse->id_warehouse)
        ->set('tgl', now()->toDateString())
        ->call('mulai')
        ->assertHasNoErrors();

    $opname = Opname::query()->firstOrFail();
    expect($opname->status)->toBe(StatusOpname::DRAFT);
    $baris = $opname->items()->firstOrFail();

    $layar->set("qtyFisik.{$baris->id_opname_item}", '99')
        ->assertSee('-1 kg')
        ->assertSee('-Rp400.000')
        ->assertSee('Dalam toleransi')
        ->call('ajukan')
        ->assertHasNoErrors()
        ->assertSee('Selesai');

    expect($opname->fresh()->status)->toBe(StatusOpname::SELESAI);
    expect(bccomp(app(InventoryService::class)->saldoBatch($warehouse->id_warehouse, $batch->id_batch), '99', 3))->toBe(0);
});

it('menahan opname di atas toleransi dan hanya Manajer Accounting yang dapat menyetujui', function () {
    $inventory = buatPengguna(Peran::INVENTORY);
    $manajer = buatPengguna(Peran::MANAJER_AKUNTANSI);
    $item = Item::factory()->create(['nama' => 'Tuna Bluefin', 'satuan_beli' => 'kg']);
    $warehouse = Warehouse::factory()->create(['nama' => 'Chiller Seafood']);
    $batch = buatBatchStok($item, $warehouse, '100.000', '650000.00');

    $layar = Livewire::actingAs($inventory)->test(OpnameManager::class)
        ->call('bukaForm')
        ->set('id_warehouse', (string) $warehouse->id_warehouse)
        ->set('tgl', now()->toDateString())
        ->call('mulai')
        ->assertHasNoErrors();

    $opname = Opname::query()->firstOrFail();
    $baris = $opname->items()->firstOrFail();

    $layar->set("qtyFisik.{$baris->id_opname_item}", 'abc')
        ->call('ajukan')
        ->assertHasErrors("qtyFisik.{$baris->id_opname_item}");

    expect($opname->fresh()->status)->toBe(StatusOpname::DRAFT);

    $layar->set("qtyFisik.{$baris->id_opname_item}", '95')
        ->assertSee('-5 kg')
        ->assertSee('-Rp3.250.000')
        ->assertSee('Di atas toleransi')
        ->call('ajukan')
        ->assertHasNoErrors()
        ->assertSee('Menunggu persetujuan')
        ->assertDontSee('Setujui');

    expect($opname->fresh()->status)->toBe(StatusOpname::MENUNGGU_APPROVAL);
    expect(StockMovement::query()->count())->toBe(0);
    expect(bccomp(app(InventoryService::class)->saldoBatch($warehouse->id_warehouse, $batch->id_batch), '100', 3))->toBe(0);

    Livewire::actingAs($inventory)->test(OpnameManager::class)
        ->call('setujui', $opname->id_opname)
        ->assertForbidden();

    Livewire::actingAs($manajer)->test(OpnameManager::class)
        ->assertSee('Periksa')
        ->call('buka', $opname->id_opname)
        ->assertSee('Setujui')
        ->assertSee('Tolak')
        ->assertSee('Di atas toleransi')
        ->call('setujui', $opname->id_opname)
        ->assertHasNoErrors();

    $selesai = $opname->fresh();
    expect($selesai->status)->toBe(StatusOpname::SELESAI);
    expect($selesai->id_approver)->toBe($manajer->id_user);
    expect(bccomp(app(InventoryService::class)->saldoBatch($warehouse->id_warehouse, $batch->id_batch), '95', 3))->toBe(0);

    $movement = StockMovement::query()->where('tipe_mutasi', TipeMutasi::OPNAME_ADJ->value)->firstOrFail();
    expect(bccomp((string) $movement->qty, '-5', 3))->toBe(0);
    expect(bccomp((string) $movement->nilai, '-3250000', 2))->toBe(0);
});

it('mengembalikan opname yang ditolak lewat layar ke draf untuk dihitung ulang', function () {
    $inventory = buatPengguna(Peran::INVENTORY);
    $manajer = buatPengguna(Peran::MANAJER_AKUNTANSI);
    $item = Item::factory()->create(['satuan_beli' => 'kg']);
    $warehouse = Warehouse::factory()->create();
    $batch = buatBatchStok($item, $warehouse, '100.000', '400000.00');

    $this->actingAs($inventory);
    $service = app(OpnameService::class);
    $opname = $service->mulai([
        'tgl' => now()->toDateString(),
        'id_warehouse' => $warehouse->id_warehouse,
        'id_user' => $inventory->id_user,
    ]);
    $baris = $opname->items->first();
    $service->simpanDraft($opname, [$baris->id_opname_item => '95']);
    $service->ajukan($opname->fresh());

    Livewire::actingAs($manajer)->test(OpnameManager::class)
        ->call('buka', $opname->id_opname)
        ->call('tolak', $opname->id_opname)
        ->assertHasNoErrors();

    expect($opname->fresh()->status)->toBe(StatusOpname::DRAFT);
    expect(bccomp(app(InventoryService::class)->saldoBatch($warehouse->id_warehouse, $batch->id_batch), '100', 3))->toBe(0);

    Livewire::actingAs($inventory)->test(OpnameManager::class)
        ->call('buka', $opname->id_opname)
        ->assertSee('Ajukan Opname')
        ->set("qtyFisik.{$baris->id_opname_item}", '99')
        ->call('ajukan')
        ->assertHasNoErrors();

    expect($opname->fresh()->status)->toBe(StatusOpname::SELESAI);
    expect(bccomp(app(InventoryService::class)->saldoBatch($warehouse->id_warehouse, $batch->id_batch), '99', 3))->toBe(0);
});

it('menampilkan peringatan stok di dashboard hanya untuk peran yang boleh melihat stok', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-22 10:00:00'));

    $item = Item::factory()->create(['nama' => 'Salmon Norwegia', 'stok_min' => '5000.000']);
    $warehouse = Warehouse::factory()->create(['nama' => 'Chiller Seafood']);
    buatBatchStok($item, $warehouse, '1.000', '400000.00', '2026-12-23', 'SAL-BESOK');

    $inventory = buatPengguna(Peran::INVENTORY);
    $this->actingAs($inventory)->get('/dashboard')
        ->assertOk()
        ->assertSee('Peringatan stok')
        ->assertSee('Salmon Norwegia')
        ->assertSee('SAL-BESOK')
        ->assertSee('Di bawah minimum');

    $purchasing = buatPengguna(Peran::PURCHASING);
    $this->actingAs($purchasing)->get('/dashboard')
        ->assertOk()
        ->assertSee('Peringatan stok')
        ->assertSee('SAL-BESOK');

    $sales = buatPengguna(Peran::SALES);
    $this->actingAs($sales)->get('/dashboard')
        ->assertOk()
        ->assertDontSee('Peringatan stok')
        ->assertDontSee('SAL-BESOK');
});

it('menampilkan galat periode tertutup saat mencatat waste', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-22 10:00:00'));

    $inventory = buatPengguna(Peran::INVENTORY);
    Period::factory()->create(['bulan' => 12, 'tahun' => 2026, 'status' => PeriodeStatus::TUTUP]);

    $item = Item::factory()->create(['satuan_beli' => 'kg']);
    $warehouse = Warehouse::factory()->create();
    $batch = buatBatchStok($item, $warehouse, '2.000', '400000.00');

    Livewire::actingAs($inventory)->test(WasteManager::class)
        ->call('bukaForm')
        ->set('id_warehouse', (string) $warehouse->id_warehouse)
        ->set('id_batch', (string) $batch->id_batch)
        ->set('jenis', JenisWaste::RUSAK->value)
        ->set('qty', '1')
        ->set('catatan', 'Rusak di chiller')
        ->call('simpan')
        ->assertHasErrors('waste')
        ->assertSee('sudah ditutup');

    expect(Waste::query()->count())->toBe(0);
    expect(bccomp(app(InventoryService::class)->saldoBatch($warehouse->id_warehouse, $batch->id_batch), '2', 3))->toBe(0);
});
