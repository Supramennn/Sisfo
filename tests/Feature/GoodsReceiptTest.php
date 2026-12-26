<?php

use App\Enums\Peran;
use App\Enums\PeriodeStatus;
use App\Enums\StatusBayar;
use App\Enums\StatusPenerimaan;
use App\Enums\StatusPo;
use App\Enums\TipeMutasi;
use App\Livewire\Pembelian\GoodsReceiptManager;
use App\Models\AuditLog;
use App\Models\Batch;
use App\Models\CashbankAccount;
use App\Models\GoodsReceipt;
use App\Models\GrItem;
use App\Models\Item;
use App\Models\Journal;
use App\Models\Period;
use App\Models\PurchaseOrder;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\AccountingService;
use App\Services\PurchaseReportService;
use App\Services\PurchasingService;
use App\Services\ReceiptEvidenceService;
use App\Services\ReceivingService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

function m3PoSiapTerima(User $purchasing, array $itemAtribut = [], array $baris = [], array $data = []): array
{
    $supplier = Supplier::factory()->create();
    $item = Item::factory()->create(array_merge([
        'kode' => 'SJ-SLM-01',
        'nama' => 'Salmon Norwegia',
        'satuan_beli' => 'kg',
        'harga_beli_terakhir' => '380000.00',
    ], $itemAtribut));

    $service = app(PurchasingService::class);
    $po = $service->simpanDraft(array_merge([
        'id_supplier' => $supplier->id_supplier,
        'id_user' => $purchasing->id_user,
        'tgl_po' => '2026-12-22',
        'tgl_dibutuhkan' => '2026-12-23',
        'items' => [array_merge([
            'id_item' => $item->id_item,
            'qty' => '5',
            'harga' => '400000',
        ], $baris)],
    ], $data));

    return [$service->kirim($po), $item, $supplier];
}

function m3PayloadTerima(PurchaseOrder $po, Warehouse $warehouse, Item $item, array $line = [], array $data = []): array
{
    return array_merge([
        'id_po' => $po->id_po,
        'id_warehouse' => $warehouse->id_warehouse,
        'tgl_terima' => '2026-12-22',
        'no_faktur_supplier' => 'INV-001',
        'suhu_terima' => '3.5',
        'items' => [array_merge([
            'id_item' => $item->id_item,
            'qty_diterima' => '2',
            'qty_ditolak' => '0',
            'no_batch' => 'SAL-001',
            'tgl_kedaluwarsa' => '2026-12-25',
            'alasan_tolak' => '',
        ], $line)],
    ], $data);
}

function m3BuatPenerimaan(User $purchasing, User $inventory): GoodsReceipt
{
    [$po, $item] = m3PoSiapTerima($purchasing);
    $warehouse = Warehouse::factory()->create();

    return app(ReceivingService::class)->simpanPenerimaan(
        m3PayloadTerima($po, $warehouse, $item, [], ['id_user' => $inventory->id_user])
    );
}

it('mencatat penerimaan sebagian, batch, saldo, kartu stok, dan status SEBAGIAN', function () {
    $purchasing = buatPengguna(Peran::PURCHASING);
    $inventory = buatPengguna(Peran::INVENTORY);
    [$po, $item] = m3PoSiapTerima($purchasing);
    $warehouse = Warehouse::factory()->create(['nama' => 'Chiller Seafood']);
    $this->actingAs($inventory);

    $receipt = app(ReceivingService::class)->simpanPenerimaan(
        m3PayloadTerima($po, $warehouse, $item, ['qty_diterima' => '2', 'no_batch' => 'SAL-001'])
    );

    expect($receipt->no_gr)->toBe('GR-0001');
    expect($receipt->no_faktur_supplier)->toBe('INV-001');
    expect(bccomp((string) $receipt->suhu_terima, '3.5', 2))->toBe(0);
    expect($receipt->status_bayar)->toBe(StatusBayar::BELUM_LUNAS);
    expect($po->fresh()->status)->toBe(StatusPo::SEBAGIAN);

    $grItem = GrItem::query()->firstOrFail();
    expect(bccomp((string) $grItem->qty_diterima, '2', 3))->toBe(0);
    expect(bccomp((string) $grItem->qty_ditolak, '0', 3))->toBe(0);
    expect(bccomp((string) $grItem->harga_satuan, '400000', 2))->toBe(0);

    $batch = Batch::query()->firstOrFail();
    expect($batch->no_batch)->toBe('SAL-001');
    expect($batch->tgl_kedaluwarsa->toDateString())->toBe('2026-12-25');
    expect(bccomp((string) $batch->qty_awal, '2', 3))->toBe(0);
    expect(bccomp((string) $batch->harga_satuan, '400000', 2))->toBe(0);

    $saldo = DB::table('stock_balances')
        ->where('id_warehouse', $warehouse->id_warehouse)
        ->where('id_batch', $batch->id_batch)
        ->first();
    expect($saldo)->not->toBeNull();
    expect(bccomp((string) $saldo->qty, '2', 3))->toBe(0);

    $movement = StockMovement::query()->firstOrFail();
    expect($movement->tipe_mutasi)->toBe(TipeMutasi::GR);
    expect($movement->ref_tipe)->toBe('GR');
    expect($movement->ref_id)->toBe($receipt->id_gr);
    expect(bccomp((string) $movement->qty, '2', 3))->toBe(0);
    expect(bccomp((string) $movement->nilai, '800000', 2))->toBe(0);

    expect(bccomp((string) $item->fresh()->harga_beli_terakhir, '400000', 2))->toBe(0);

    $logItem = AuditLog::query()
        ->where('tabel', 'items')
        ->where('id_record', $item->id_item)
        ->where('aksi', 'UPDATE')
        ->latest('id_log')
        ->first();

    expect($logItem)->not->toBeNull();
    expect($logItem->id_user)->toBe($inventory->id_user);
    expect($logItem->waktu)->not->toBeNull();
    expect(bccomp((string) $logItem->nilai_lama['harga_beli_terakhir'], '380000', 2))->toBe(0);
    expect(bccomp((string) $logItem->nilai_baru['harga_beli_terakhir'], '400000', 2))->toBe(0);

    expect(AuditLog::query()->where('tabel', 'goods_receipts')->where('aksi', 'CREATE')->count())->toBe(1);
    expect(AuditLog::query()->where('tabel', 'batches')->where('aksi', 'CREATE')->count())->toBe(1);
    expect(AuditLog::query()->where('tabel', 'stock_movements')->where('aksi', 'CREATE')->count())->toBe(1);
});

it('menyelesaikan PO saat sisa qty diterima dan menyimpan batch terpisah', function () {
    $purchasing = buatPengguna(Peran::PURCHASING);
    $inventory = buatPengguna(Peran::INVENTORY);
    [$po, $item] = m3PoSiapTerima($purchasing);
    $warehouse = Warehouse::factory()->create();
    $this->actingAs($inventory);
    $service = app(ReceivingService::class);

    $service->simpanPenerimaan(
        m3PayloadTerima($po, $warehouse, $item, [
            'qty_diterima' => '2',
            'no_batch' => 'SAL-001',
            'tgl_kedaluwarsa' => '2026-12-25',
        ])
    );

    expect($po->fresh()->status)->toBe(StatusPo::SEBAGIAN);

    $service->simpanPenerimaan(
        m3PayloadTerima($po, $warehouse, $item, [
            'qty_diterima' => '3',
            'no_batch' => 'SAL-002',
            'tgl_kedaluwarsa' => '2026-12-27',
        ])
    );

    expect($po->fresh()->status)->toBe(StatusPo::SELESAI);
    expect(Batch::query()->count())->toBe(2);
    expect(DB::table('stock_balances')->count())->toBe(2);
    expect(bccomp((string) DB::table('stock_balances')->sum('qty'), '5', 3))->toBe(0);
    expect(StockMovement::query()->count())->toBe(2);
});

it('memperbarui harga beli terakhir pada setiap penerimaan dan mencatat nilai lama baru', function () {
    $purchasing = buatPengguna(Peran::PURCHASING);
    $inventory = buatPengguna(Peran::INVENTORY);
    [$po, $item, $supplier] = m3PoSiapTerima($purchasing);
    $warehouse = Warehouse::factory()->create();
    $this->actingAs($inventory);

    app(ReceivingService::class)->simpanPenerimaan(
        m3PayloadTerima($po, $warehouse, $item, ['qty_diterima' => '2', 'no_batch' => 'SAL-001'])
    );
    expect(bccomp((string) $item->fresh()->harga_beli_terakhir, '400000', 2))->toBe(0);

    $service = app(PurchasingService::class);
    $po2 = $service->simpanDraft([
        'id_supplier' => $supplier->id_supplier,
        'id_user' => $purchasing->id_user,
        'tgl_po' => '2026-12-22',
        'tgl_dibutuhkan' => '2026-12-23',
        'items' => [[
            'id_item' => $item->id_item,
            'qty' => '1',
            'harga' => '420000',
        ]],
    ]);
    $service->kirim($po2);

    app(ReceivingService::class)->simpanPenerimaan(
        m3PayloadTerima($po2, $warehouse, $item, [
            'qty_diterima' => '1',
            'no_batch' => 'SAL-002',
            'tgl_kedaluwarsa' => '2026-12-26',
        ])
    );

    expect(bccomp((string) $item->fresh()->harga_beli_terakhir, '420000', 2))->toBe(0);

    $log = AuditLog::query()
        ->where('tabel', 'items')
        ->where('id_record', $item->id_item)
        ->where('aksi', 'UPDATE')
        ->latest('id_log')
        ->first();

    expect($log)->not->toBeNull();
    expect(bccomp((string) $log->nilai_lama['harga_beli_terakhir'], '400000', 2))->toBe(0);
    expect(bccomp((string) $log->nilai_baru['harga_beli_terakhir'], '420000', 2))->toBe(0);
});

it('menyimpan qty diterima melebihi sisa PO sebagai menunggu persetujuan tanpa mengubah stok', function () {
    $purchasing = buatPengguna(Peran::PURCHASING);
    $inventory = buatPengguna(Peran::INVENTORY);
    [$po, $item] = m3PoSiapTerima($purchasing);
    $warehouse = Warehouse::factory()->create();
    $this->actingAs($inventory);
    $service = app(ReceivingService::class);

    $receipt = $service->simpanPenerimaan(
        m3PayloadTerima($po, $warehouse, $item, ['qty_diterima' => '6', 'no_batch' => 'SAL-LEBIH'])
    );

    expect($receipt->status)->toBe(StatusPenerimaan::MENUNGGU_APPROVAL);
    expect(GoodsReceipt::query()->count())->toBe(1);
    expect(GrItem::query()->count())->toBe(1);
    $grItem = GrItem::query()->firstOrFail();
    expect($grItem->no_batch)->toBe('SAL-LEBIH');
    expect($grItem->tgl_kedaluwarsa->toDateString())->toBe('2026-12-25');

    expect(Batch::query()->count())->toBe(0);
    expect(DB::table('stock_balances')->count())->toBe(0);
    expect(StockMovement::query()->count())->toBe(0);
    expect(Journal::query()->count())->toBe(0);
    expect($po->fresh()->status)->toBe(StatusPo::DIKIRIM);
    expect(bccomp((string) $item->fresh()->harga_beli_terakhir, '380000', 2))->toBe(0);

    $service->simpanPenerimaan(
        m3PayloadTerima($po, $warehouse, $item, ['qty_diterima' => '3', 'no_batch' => 'SAL-001'])
    );

    expect($service->sisaPerItem($po->fresh('items'))[$item->id_item])->toBe('2.000');

    $pendingLagi = $service->simpanPenerimaan(
        m3PayloadTerima($po, $warehouse, $item, ['qty_diterima' => '3', 'no_batch' => 'SAL-002'])
    );

    expect($pendingLagi->status)->toBe(StatusPenerimaan::MENUNGGU_APPROVAL);
    expect(GoodsReceipt::query()->count())->toBe(3);
    expect($po->fresh()->status)->toBe(StatusPo::SEBAGIAN);
    expect(bccomp((string) DB::table('stock_balances')->sum('qty'), '3', 3))->toBe(0);
});

it('menolak qty ditolak melebihi sisa PO saat qty diterima masih dalam sisa', function () {
    $purchasing = buatPengguna(Peran::PURCHASING);
    $inventory = buatPengguna(Peran::INVENTORY);
    [$po, $item] = m3PoSiapTerima($purchasing);
    $warehouse = Warehouse::factory()->create();
    $this->actingAs($inventory);

    expect(fn () => app(ReceivingService::class)->simpanPenerimaan(
        m3PayloadTerima($po, $warehouse, $item, [
            'qty_diterima' => '2',
            'qty_ditolak' => '4',
            'alasan_tolak' => 'Tidak sesuai spesifikasi',
        ])
    ))->toThrow(DomainException::class, 'melebihi sisa PO');

    expect(GoodsReceipt::query()->count())->toBe(0);
    expect(Batch::query()->count())->toBe(0);
});

it('mewajibkan alasan saat menolak item dan tidak menambah batch atau stok', function () {
    $purchasing = buatPengguna(Peran::PURCHASING);
    $inventory = buatPengguna(Peran::INVENTORY);
    [$po, $item] = m3PoSiapTerima($purchasing);
    $warehouse = Warehouse::factory()->create();
    $this->actingAs($inventory);
    $service = app(ReceivingService::class);

    expect(fn () => $service->simpanPenerimaan(
        m3PayloadTerima($po, $warehouse, $item, [
            'qty_diterima' => '0',
            'qty_ditolak' => '1',
            'no_batch' => '',
            'tgl_kedaluwarsa' => null,
            'alasan_tolak' => '',
        ])
    ))->toThrow(InvalidArgumentException::class, 'Alasan penolakan');

    expect(GoodsReceipt::query()->count())->toBe(0);

    $receipt = $service->simpanPenerimaan(
        m3PayloadTerima($po, $warehouse, $item, [
            'qty_diterima' => '0',
            'qty_ditolak' => '1',
            'no_batch' => '',
            'tgl_kedaluwarsa' => null,
            'alasan_tolak' => 'Rusak saat pengiriman',
        ])
    );

    expect($receipt->no_gr)->toBe('GR-0001');
    $grItem = GrItem::query()->firstOrFail();
    expect(bccomp((string) $grItem->qty_ditolak, '1', 3))->toBe(0);
    expect($grItem->alasan_tolak)->toBe('Rusak saat pengiriman');
    expect(Batch::query()->count())->toBe(0);
    expect(DB::table('stock_balances')->count())->toBe(0);
    expect(StockMovement::query()->count())->toBe(0);
    expect($po->fresh()->status)->toBe(StatusPo::DIKIRIM);
    expect(bccomp((string) $item->fresh()->harga_beli_terakhir, '380000', 2))->toBe(0);

    $service->simpanPenerimaan(
        m3PayloadTerima($po, $warehouse, $item, ['qty_diterima' => '5', 'no_batch' => 'SAL-001'])
    );

    expect($po->fresh()->status)->toBe(StatusPo::SELESAI);
});

it('menolak penerimaan pada periode TUTUP', function () {
    $purchasing = buatPengguna(Peran::PURCHASING);
    $inventory = buatPengguna(Peran::INVENTORY);
    [$po, $item] = m3PoSiapTerima($purchasing);
    $warehouse = Warehouse::factory()->create();
    Period::factory()->create(['bulan' => 12, 'tahun' => 2026, 'status' => PeriodeStatus::TUTUP]);
    $this->actingAs($inventory);

    expect(fn () => app(ReceivingService::class)->simpanPenerimaan(
        m3PayloadTerima($po, $warehouse, $item)
    ))->toThrow(DomainException::class, 'sudah ditutup');

    expect(GoodsReceipt::query()->count())->toBe(0);
    expect(Batch::query()->count())->toBe(0);
    expect(StockMovement::query()->count())->toBe(0);
    expect($po->fresh()->status)->toBe(StatusPo::DIKIRIM);
    expect(bccomp((string) $item->fresh()->harga_beli_terakhir, '380000', 2))->toBe(0);
});

it('menolak batch dengan kedaluwarsa tidak setelah tanggal terima', function () {
    $purchasing = buatPengguna(Peran::PURCHASING);
    $inventory = buatPengguna(Peran::INVENTORY);
    [$po, $item] = m3PoSiapTerima($purchasing);
    $warehouse = Warehouse::factory()->create();
    $this->actingAs($inventory);

    expect(fn () => app(ReceivingService::class)->simpanPenerimaan(
        m3PayloadTerima($po, $warehouse, $item, ['tgl_kedaluwarsa' => '2026-12-22'])
    ))->toThrow(InvalidArgumentException::class, 'harus setelah tanggal terima');

    expect(GoodsReceipt::query()->count())->toBe(0);
    expect(Batch::query()->count())->toBe(0);
});

it('hanya menerima PO berstatus DIKIRIM atau SEBAGIAN', function () {
    $purchasing = buatPengguna(Peran::PURCHASING);
    $inventory = buatPengguna(Peran::INVENTORY);
    $supplier = Supplier::factory()->create();
    $item = Item::factory()->create();
    $warehouse = Warehouse::factory()->create();

    $po = app(PurchasingService::class)->simpanDraft([
        'id_supplier' => $supplier->id_supplier,
        'id_user' => $purchasing->id_user,
        'tgl_po' => '2026-12-22',
        'tgl_dibutuhkan' => '2026-12-23',
        'items' => [[
            'id_item' => $item->id_item,
            'qty' => '5',
            'harga' => '400000',
        ]],
    ]);

    $this->actingAs($inventory);

    expect(fn () => app(ReceivingService::class)->simpanPenerimaan(
        m3PayloadTerima($po, $warehouse, $item)
    ))->toThrow(DomainException::class, 'hanya dapat dicatat untuk PO berstatus DIKIRIM atau SEBAGIAN');

    expect(GoodsReceipt::query()->count())->toBe(0);
});

it('mencatat penerimaan lewat layar dengan banner suhu dan qty lalu menyimpannya', function () {
    $purchasing = buatPengguna(Peran::PURCHASING);
    $inventory = buatPengguna(Peran::INVENTORY);
    [$po, $item] = m3PoSiapTerima($purchasing);
    $warehouse = Warehouse::factory()->create(['nama' => 'Chiller Seafood']);

    Livewire::actingAs($inventory)
        ->test(GoodsReceiptManager::class)
        ->assertSee('Penerimaan Barang')
        ->call('bukaForm')
        ->assertSee('Catat Penerimaan')
        ->set('id_po', (string) $po->id_po)
        ->assertSee('Salmon Norwegia')
        ->set('id_warehouse', (string) $warehouse->id_warehouse)
        ->set('tgl_terima', '2026-12-22')
        ->set('no_faktur_supplier', 'INV-001')
        ->set('suhu_terima', '8')
        ->assertSee('melebihi batas')
        ->set('lines.0.qty_diterima', '6')
        ->assertSee('melebihi sisa PO')
        ->set('lines.0.qty_diterima', '2')
        ->set('lines.0.no_batch', 'SAL-001')
        ->set('lines.0.tgl_kedaluwarsa', '2026-12-25')
        ->set('suhu_terima', '3.5')
        ->assertDontSee('melebihi batas')
        ->call('simpan')
        ->assertHasNoErrors();

    expect(GoodsReceipt::query()->count())->toBe(1);
    expect($po->fresh()->status)->toBe(StatusPo::SEBAGIAN);
    expect(bccomp((string) $item->fresh()->harga_beli_terakhir, '400000', 2))->toBe(0);
    expect(bccomp((string) DB::table('stock_balances')->sum('qty'), '2', 3))->toBe(0);
    expect(Batch::query()->firstOrFail()->no_batch)->toBe('SAL-001');
});

it('menolak suhu terima di atas batas pada layanan dan layar', function () {
    $purchasing = buatPengguna(Peran::PURCHASING);
    $inventory = buatPengguna(Peran::INVENTORY);
    [$po, $item] = m3PoSiapTerima($purchasing);
    $warehouse = Warehouse::factory()->create();

    $this->actingAs($inventory);

    expect(fn () => app(ReceivingService::class)->simpanPenerimaan(
        m3PayloadTerima($po, $warehouse, $item, [], ['suhu_terima' => '8'])
    ))->toThrow(DomainException::class, 'melebihi batas');

    expect(GoodsReceipt::query()->count())->toBe(0);

    Livewire::actingAs($inventory)
        ->test(GoodsReceiptManager::class)
        ->call('bukaForm')
        ->set('id_po', (string) $po->id_po)
        ->set('id_warehouse', (string) $warehouse->id_warehouse)
        ->set('tgl_terima', '2026-12-22')
        ->set('no_faktur_supplier', 'INV-002')
        ->set('suhu_terima', '8')
        ->set('lines.0.qty_diterima', '2')
        ->set('lines.0.no_batch', 'SAL-002')
        ->set('lines.0.tgl_kedaluwarsa', '2026-12-25')
        ->call('simpan')
        ->assertHasErrors('penerimaan')
        ->assertSee('melebihi batas');

    expect(GoodsReceipt::query()->count())->toBe(0);
});

it('tombol tolak item mengisi qty ditolak dan mewajibkan alasan', function () {
    $purchasing = buatPengguna(Peran::PURCHASING);
    $inventory = buatPengguna(Peran::INVENTORY);
    [$po] = m3PoSiapTerima($purchasing);
    $warehouse = Warehouse::factory()->create();

    Livewire::actingAs($inventory)
        ->test(GoodsReceiptManager::class)
        ->call('bukaForm')
        ->set('id_po', (string) $po->id_po)
        ->call('tolakItem', 0)
        ->assertSet('lines.0.qty_diterima', '0')
        ->assertSet('lines.0.qty_ditolak', '5.000')
        ->set('id_warehouse', (string) $warehouse->id_warehouse)
        ->set('tgl_terima', '2026-12-22')
        ->set('no_faktur_supplier', 'INV-001')
        ->set('suhu_terima', '3.5')
        ->call('simpan')
        ->assertHasErrors('lines.0.alasan_tolak');

    expect(GoodsReceipt::query()->count())->toBe(0);
});

it('memvalidasi form penerimaan di server', function () {
    $purchasing = buatPengguna(Peran::PURCHASING);
    $inventory = buatPengguna(Peran::INVENTORY);
    [$po] = m3PoSiapTerima($purchasing);
    $warehouse = Warehouse::factory()->create();

    Livewire::actingAs($inventory)
        ->test(GoodsReceiptManager::class)
        ->call('bukaForm')
        ->set('id_po', (string) $po->id_po)
        ->set('id_warehouse', (string) $warehouse->id_warehouse)
        ->set('tgl_terima', '2026-12-22')
        ->set('no_faktur_supplier', 'INV-001')
        ->set('suhu_terima', '3.5')
        ->call('simpan')
        ->assertHasErrors('penerimaan');

    Livewire::actingAs($inventory)
        ->test(GoodsReceiptManager::class)
        ->call('bukaForm')
        ->set('id_po', (string) $po->id_po)
        ->set('id_warehouse', (string) $warehouse->id_warehouse)
        ->set('tgl_terima', '2026-12-22')
        ->set('no_faktur_supplier', 'INV-001')
        ->set('suhu_terima', '3.5')
        ->set('lines.0.qty_diterima', '1')
        ->call('simpan')
        ->assertHasErrors(['lines.0.no_batch', 'lines.0.tgl_kedaluwarsa']);

    expect(GoodsReceipt::query()->count())->toBe(0);
});

it('menampilkan galat saat menyimpan penerimaan di periode tertutup', function () {
    $purchasing = buatPengguna(Peran::PURCHASING);
    $inventory = buatPengguna(Peran::INVENTORY);
    [$po] = m3PoSiapTerima($purchasing);
    $warehouse = Warehouse::factory()->create();
    Period::factory()->create(['bulan' => 12, 'tahun' => 2026, 'status' => PeriodeStatus::TUTUP]);

    Livewire::actingAs($inventory)
        ->test(GoodsReceiptManager::class)
        ->call('bukaForm')
        ->set('id_po', (string) $po->id_po)
        ->set('id_warehouse', (string) $warehouse->id_warehouse)
        ->set('tgl_terima', '2026-12-22')
        ->set('no_faktur_supplier', 'INV-001')
        ->set('suhu_terima', '3.5')
        ->set('lines.0.qty_diterima', '2')
        ->set('lines.0.no_batch', 'SAL-001')
        ->set('lines.0.tgl_kedaluwarsa', '2026-12-25')
        ->call('simpan')
        ->assertHasErrors('penerimaan')
        ->assertSee('sudah ditutup');

    expect(GoodsReceipt::query()->count())->toBe(0);
});

it('menolak penghapusan penerimaan yang sudah diposting', function () {
    $purchasing = buatPengguna(Peran::PURCHASING);
    $inventory = buatPengguna(Peran::INVENTORY);
    [$po, $item] = m3PoSiapTerima($purchasing);
    $warehouse = Warehouse::factory()->create();
    $this->actingAs($inventory);

    $receipt = app(ReceivingService::class)->simpanPenerimaan(
        m3PayloadTerima($po, $warehouse, $item)
    );

    expect(fn () => $receipt->delete())->toThrow(LogicException::class);
    expect(GoodsReceipt::query()->count())->toBe(1);
});

it('membatalkan seluruh perubahan bila gagal di tengah posting penerimaan', function () {
    $purchasing = buatPengguna(Peran::PURCHASING);
    $inventory = buatPengguna(Peran::INVENTORY);
    [$po, $item] = m3PoSiapTerima($purchasing);
    $warehouse = Warehouse::factory()->create();
    $this->actingAs($inventory);

    DB::listen(function ($query) {
        if (str_contains($query->sql, 'harga_beli_terakhir')) {
            throw new RuntimeException('gagal di tengah posting');
        }
    });

    expect(fn () => app(ReceivingService::class)->simpanPenerimaan(
        m3PayloadTerima($po, $warehouse, $item)
    ))->toThrow(RuntimeException::class, 'gagal di tengah posting');

    expect(GoodsReceipt::query()->count())->toBe(0);
    expect(GrItem::query()->count())->toBe(0);
    expect(Batch::query()->count())->toBe(0);
    expect(DB::table('stock_balances')->count())->toBe(0);
    expect(StockMovement::query()->count())->toBe(0);
    expect($po->fresh()->status)->toBe(StatusPo::DIKIRIM);
    expect(bccomp((string) $item->fresh()->harga_beli_terakhir, '380000', 2))->toBe(0);
    expect(AuditLog::query()
        ->whereIn('tabel', ['goods_receipts', 'gr_items', 'batches', 'stock_movements'])
        ->count())->toBe(0);
    expect(AuditLog::query()->where('tabel', 'items')->where('aksi', 'UPDATE')->count())->toBe(0);
});

it('memposting penerimaan menunggu setelah disetujui Manajer Accounting', function () {
    $purchasing = buatPengguna(Peran::PURCHASING);
    $inventory = buatPengguna(Peran::INVENTORY);
    $manajer = buatPengguna(Peran::MANAJER_AKUNTANSI);
    [$po, $item] = m3PoSiapTerima($purchasing);
    $warehouse = Warehouse::factory()->create();
    $this->actingAs($inventory);

    $service = app(ReceivingService::class);
    $receipt = $service->simpanPenerimaan(
        m3PayloadTerima($po, $warehouse, $item, ['qty_diterima' => '6', 'no_batch' => 'SAL-LEBIH'])
    );

    expect($receipt->status)->toBe(StatusPenerimaan::MENUNGGU_APPROVAL);

    $this->actingAs($manajer);
    $disetujui = $service->setujui($receipt, $manajer);

    expect($disetujui->status)->toBe(StatusPenerimaan::SELESAI);
    expect((int) $disetujui->id_approver)->toBe($manajer->id_user);
    expect($disetujui->tgl_approval?->toDateString())->toBe(now()->toDateString());

    $batch = Batch::query()->firstOrFail();
    expect($batch->no_batch)->toBe('SAL-LEBIH');
    expect($batch->tgl_kedaluwarsa->toDateString())->toBe('2026-12-25');
    expect(bccomp((string) $batch->qty_awal, '6', 3))->toBe(0);
    expect(bccomp((string) DB::table('stock_balances')->sum('qty'), '6', 3))->toBe(0);
    expect(StockMovement::query()->count())->toBe(1);
    expect($po->fresh()->status)->toBe(StatusPo::SELESAI);
    expect(bccomp((string) $item->fresh()->harga_beli_terakhir, '400000', 2))->toBe(0);

    $journal = Journal::query()->with('lines')->firstOrFail();
    expect($journal->ref_tipe)->toBe('GR');
    expect((int) $journal->ref_id)->toBe((int) $receipt->id_gr);
    expect((int) $journal->id_user)->toBe((int) $manajer->id_user);
    $debit = '0.00';
    $kredit = '0.00';
    foreach ($journal->lines as $line) {
        $debit = bcadd($debit, (string) $line->debit, 2);
        $kredit = bcadd($kredit, (string) $line->kredit, 2);
    }
    expect(bccomp($debit, '2400000', 2))->toBe(0);
    expect(bccomp($debit, $kredit, 2))->toBe(0);

    $log = AuditLog::query()
        ->where('tabel', 'goods_receipts')
        ->where('id_record', $receipt->id_gr)
        ->where('aksi', 'UPDATE')
        ->latest('id_log')
        ->first();
    expect($log)->not->toBeNull();
    expect($log->nilai_lama['status'])->toBe('MENUNGGU_APPROVAL');
    expect($log->nilai_baru['status'])->toBe('SELESAI');
});

it('hanya Manajer Accounting yang dapat menyetujui atau menolak penerimaan', function () {
    $purchasing = buatPengguna(Peran::PURCHASING);
    $inventory = buatPengguna(Peran::INVENTORY);
    [$po, $item] = m3PoSiapTerima($purchasing);
    $warehouse = Warehouse::factory()->create();
    $this->actingAs($inventory);
    $service = app(ReceivingService::class);
    $receipt = $service->simpanPenerimaan(
        m3PayloadTerima($po, $warehouse, $item, ['qty_diterima' => '6', 'no_batch' => 'SAL-LEBIH'])
    );

    foreach ([Peran::INVENTORY, Peran::PURCHASING, Peran::SALES, Peran::FINANCE] as $peran) {
        $lain = buatPengguna($peran);
        expect(fn () => $service->setujui($receipt, $lain))->toThrow(AuthorizationException::class);
        expect(fn () => $service->tolak($receipt, 'Tidak sesuai', $lain))->toThrow(AuthorizationException::class);
    }

    expect($receipt->fresh()->status)->toBe(StatusPenerimaan::MENUNGGU_APPROVAL);
    expect(Batch::query()->count())->toBe(0);
    expect(Journal::query()->count())->toBe(0);

    Livewire::actingAs($inventory)
        ->test(GoodsReceiptManager::class)
        ->call('setujui', $receipt->id_gr)
        ->assertForbidden();

    Livewire::actingAs($lain = buatPengguna(Peran::PURCHASING))
        ->test(GoodsReceiptManager::class)
        ->call('tolak', $receipt->id_gr)
        ->assertForbidden();
});

it('menolak penerimaan menunggu dengan alasan tanpa mengubah stok maupun PO', function () {
    $purchasing = buatPengguna(Peran::PURCHASING);
    $inventory = buatPengguna(Peran::INVENTORY);
    $manajer = buatPengguna(Peran::MANAJER_AKUNTANSI);
    [$po, $item] = m3PoSiapTerima($purchasing);
    $warehouse = Warehouse::factory()->create();
    $this->actingAs($inventory);

    $service = app(ReceivingService::class);
    $receipt = $service->simpanPenerimaan(
        m3PayloadTerima($po, $warehouse, $item, ['qty_diterima' => '6', 'no_batch' => 'SAL-LEBIH'])
    );

    $this->actingAs($manajer);
    expect(fn () => $service->tolak($receipt, '   ', $manajer))
        ->toThrow(InvalidArgumentException::class, 'Alasan penolakan');

    $ditolak = $service->tolak($receipt, 'Melebihi kesepakatan supplier', $manajer);

    expect($ditolak->status)->toBe(StatusPenerimaan::DITOLAK);
    expect((int) $ditolak->id_approver)->toBe($manajer->id_user);
    expect($ditolak->tgl_approval)->not->toBeNull();
    expect($ditolak->alasan_tolak)->toBe('Melebihi kesepakatan supplier');
    expect(Batch::query()->count())->toBe(0);
    expect(DB::table('stock_balances')->count())->toBe(0);
    expect(StockMovement::query()->count())->toBe(0);
    expect(Journal::query()->count())->toBe(0);
    expect($po->fresh()->status)->toBe(StatusPo::DIKIRIM);
    expect(bccomp((string) $item->fresh()->harga_beli_terakhir, '380000', 2))->toBe(0);
    expect(fn () => $service->setujui($ditolak, $manajer))->toThrow(DomainException::class, 'MENUNGGU_APPROVAL');
    expect(fn () => $service->tolak($ditolak, 'Lagi', $manajer))->toThrow(DomainException::class, 'MENUNGGU_APPROVAL');

    $this->actingAs($inventory);
    $service->simpanPenerimaan(
        m3PayloadTerima($po, $warehouse, $item, ['qty_diterima' => '5', 'no_batch' => 'SAL-001'])
    );

    expect($po->fresh()->status)->toBe(StatusPo::SELESAI);
    expect(bccomp((string) DB::table('stock_balances')->sum('qty'), '5', 3))->toBe(0);
});

it('menggulung seluruh posting persetujuan bila gagal di tengah', function () {
    $purchasing = buatPengguna(Peran::PURCHASING);
    $inventory = buatPengguna(Peran::INVENTORY);
    $manajer = buatPengguna(Peran::MANAJER_AKUNTANSI);
    [$po, $item] = m3PoSiapTerima($purchasing);
    $warehouse = Warehouse::factory()->create();
    $this->actingAs($inventory);
    $service = app(ReceivingService::class);
    $receipt = $service->simpanPenerimaan(
        m3PayloadTerima($po, $warehouse, $item, ['qty_diterima' => '6', 'no_batch' => 'SAL-LEBIH'])
    );

    $this->actingAs($manajer);
    DB::listen(function ($query) {
        if (str_contains($query->sql, 'harga_beli_terakhir')) {
            throw new RuntimeException('gagal saat persetujuan');
        }
    });

    expect(fn () => $service->setujui($receipt, $manajer))
        ->toThrow(RuntimeException::class, 'gagal saat persetujuan');

    $segar = $receipt->fresh();
    expect($segar->status)->toBe(StatusPenerimaan::MENUNGGU_APPROVAL);
    expect($segar->id_approver)->toBeNull();
    expect($segar->tgl_approval)->toBeNull();
    expect(Batch::query()->count())->toBe(0);
    expect(DB::table('stock_balances')->count())->toBe(0);
    expect(StockMovement::query()->count())->toBe(0);
    expect(Journal::query()->count())->toBe(0);
    expect($po->fresh()->status)->toBe(StatusPo::DIKIRIM);
    expect(bccomp((string) $item->fresh()->harga_beli_terakhir, '380000', 2))->toBe(0);
});

it('menolak persetujuan bila periode penerimaan sudah ditutup', function () {
    $purchasing = buatPengguna(Peran::PURCHASING);
    $inventory = buatPengguna(Peran::INVENTORY);
    $manajer = buatPengguna(Peran::MANAJER_AKUNTANSI);
    [$po, $item] = m3PoSiapTerima($purchasing);
    $warehouse = Warehouse::factory()->create();
    $this->actingAs($inventory);
    $service = app(ReceivingService::class);
    $receipt = $service->simpanPenerimaan(
        m3PayloadTerima($po, $warehouse, $item, ['qty_diterima' => '6', 'no_batch' => 'SAL-LEBIH'])
    );

    Period::factory()->create(['bulan' => 12, 'tahun' => 2026, 'status' => PeriodeStatus::TUTUP]);
    $this->actingAs($manajer);

    expect(fn () => $service->setujui($receipt, $manajer))
        ->toThrow(DomainException::class, 'sudah ditutup');

    expect($receipt->fresh()->status)->toBe(StatusPenerimaan::MENUNGGU_APPROVAL);
    expect(Batch::query()->count())->toBe(0);
    expect(Journal::query()->count())->toBe(0);
});

it('tidak menghitung penerimaan menunggu atau ditolak pada hutang dan laporan pembelian', function () {
    $purchasing = buatPengguna(Peran::PURCHASING);
    $inventory = buatPengguna(Peran::INVENTORY);
    $manajer = buatPengguna(Peran::MANAJER_AKUNTANSI);
    [$po, $item] = m3PoSiapTerima($purchasing);
    $warehouse = Warehouse::factory()->create();
    $this->actingAs($inventory);
    $service = app(ReceivingService::class);
    $pending = $service->simpanPenerimaan(
        m3PayloadTerima($po, $warehouse, $item, ['qty_diterima' => '6', 'no_batch' => 'SAL-LEBIH'])
    );
    $ditolak = $service->simpanPenerimaan(
        m3PayloadTerima($po, $warehouse, $item, ['qty_diterima' => '7', 'no_batch' => 'SAL-TOLAK'])
    );
    $this->actingAs($manajer);
    $service->tolak($ditolak, 'Salah kirim', $manajer);

    $akuntansi = app(AccountingService::class);
    $laporan = app(PurchaseReportService::class);

    expect($akuntansi->daftarHutang())->toBe([]);
    expect($laporan->analisisPo()['total_diterima'])->toBe('0.000');
    expect($laporan->laporanPo()['total_qty_diterima'])->toBe('0.000');
    expect($laporan->laporanPo()['rows'][0]['jumlah_penerimaan'])->toBe(0);
    expect($laporan->purchaseAging()['rows'])->toBe([]);
    expect(fn () => $akuntansi->catatPembayaran([
        'id_gr' => $pending->id_gr,
        'id_kasbank' => CashbankAccount::query()->firstOrFail()->id_kasbank,
        'tgl' => '2026-12-23',
        'jumlah' => '100000',
    ], $manajer))->toThrow(DomainException::class, 'belum disetujui');

    $service->setujui($pending, $manajer);

    expect($akuntansi->daftarHutang())->toHaveCount(1);
    expect($laporan->analisisPo()['total_diterima'])->toBe('6.000');
    expect($laporan->laporanPo()['rows'][0]['jumlah_penerimaan'])->toBe(1);
});

it('meninjau, menolak, dan menyetujui penerimaan lewat layar sesuai peran', function () {
    $purchasing = buatPengguna(Peran::PURCHASING);
    $inventory = buatPengguna(Peran::INVENTORY);
    $manajer = buatPengguna(Peran::MANAJER_AKUNTANSI);
    [$po, $item] = m3PoSiapTerima($purchasing);
    $warehouse = Warehouse::factory()->create(['nama' => 'Chiller Seafood']);

    Livewire::actingAs($inventory)
        ->test(GoodsReceiptManager::class)
        ->call('bukaForm')
        ->set('id_po', (string) $po->id_po)
        ->set('id_warehouse', (string) $warehouse->id_warehouse)
        ->set('tgl_terima', '2026-12-22')
        ->set('no_faktur_supplier', 'INV-LEBIH')
        ->set('suhu_terima', '3.5')
        ->set('lines.0.qty_diterima', '6')
        ->assertSee('Menunggu Persetujuan Manajer Accounting')
        ->set('lines.0.no_batch', 'SAL-LEBIH')
        ->set('lines.0.tgl_kedaluwarsa', '2026-12-25')
        ->call('simpan')
        ->assertHasNoErrors();

    $pending = GoodsReceipt::query()->firstOrFail();
    expect($pending->status)->toBe(StatusPenerimaan::MENUNGGU_APPROVAL);
    expect(Batch::query()->count())->toBe(0);

    Livewire::actingAs($inventory)
        ->test(GoodsReceiptManager::class)
        ->call('bukaDetail', $pending->id_gr)
        ->assertDontSee('Setujui & Posting');

    Livewire::actingAs($manajer)
        ->test(GoodsReceiptManager::class)
        ->assertSee('Menunggu Persetujuan')
        ->call('bukaDetail', $pending->id_gr)
        ->assertSee('Setujui & Posting')
        ->call('tolak', $pending->id_gr)
        ->assertHasErrors('alasanPenolakan')
        ->set('alasanPenolakan', 'Qty tidak sesuai PO')
        ->call('tolak', $pending->id_gr)
        ->assertHasNoErrors()
        ->assertSee('Ditolak');

    expect($pending->fresh()->status)->toBe(StatusPenerimaan::DITOLAK);
    expect($pending->fresh()->alasan_tolak)->toBe('Qty tidak sesuai PO');

    Livewire::actingAs($inventory)
        ->test(GoodsReceiptManager::class)
        ->call('bukaForm')
        ->set('id_po', (string) $po->id_po)
        ->set('id_warehouse', (string) $warehouse->id_warehouse)
        ->set('tgl_terima', '2026-12-22')
        ->set('no_faktur_supplier', 'INV-LEBIH-2')
        ->set('suhu_terima', '3.5')
        ->set('lines.0.qty_diterima', '7')
        ->set('lines.0.no_batch', 'SAL-LEBIH-2')
        ->set('lines.0.tgl_kedaluwarsa', '2026-12-25')
        ->call('simpan')
        ->assertHasNoErrors();

    $kedua = GoodsReceipt::query()->where('no_gr', '!=', $pending->no_gr)->firstOrFail();

    Livewire::actingAs($manajer)
        ->test(GoodsReceiptManager::class)
        ->call('bukaDetail', $kedua->id_gr)
        ->call('setujui', $kedua->id_gr)
        ->assertHasNoErrors();

    expect($kedua->fresh()->status)->toBe(StatusPenerimaan::SELESAI);
    expect(Batch::query()->count())->toBe(1);
    expect($po->fresh()->status)->toBe(StatusPo::SELESAI);
});

it('menyimpan penerimaan dengan bukti opsional ke penyimpanan privat', function () {
    Storage::fake('local');
    config(['senju.bukti_penerimaan_disk' => 'local']);
    $purchasing = buatPengguna(Peran::PURCHASING);
    $inventory = buatPengguna(Peran::INVENTORY);
    [$po, $item] = m3PoSiapTerima($purchasing);
    $warehouse = Warehouse::factory()->create();
    $isiPdf = "%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF";

    Livewire::actingAs($inventory)
        ->test(GoodsReceiptManager::class)
        ->call('bukaForm')
        ->set('id_po', (string) $po->id_po)
        ->set('id_warehouse', (string) $warehouse->id_warehouse)
        ->set('tgl_terima', '2026-12-22')
        ->set('no_faktur_supplier', 'INV-BUKTI')
        ->set('suhu_terima', '3.5')
        ->set('lines.0.qty_diterima', '2')
        ->set('lines.0.no_batch', 'SAL-BUKTI')
        ->set('lines.0.tgl_kedaluwarsa', '2026-12-25')
        ->set('bukti', UploadedFile::fake()->createWithContent('faktur-supplier.pdf', $isiPdf))
        ->call('simpan')
        ->assertHasNoErrors();

    $receipt = GoodsReceipt::query()->firstOrFail();
    expect($receipt->bukti_path)->toStartWith('bukti-penerimaan/');
    expect($receipt->bukti_nama_asli)->toBe('faktur-supplier.pdf');
    expect($receipt->bukti_mime)->toBe('application/pdf');
    expect($receipt->bukti_ukuran)->toBe(strlen($isiPdf));
    Storage::disk('local')->assertExists($receipt->bukti_path);
    expect(Storage::disk('local')->get($receipt->bukti_path))->toBe($isiPdf);
});

it('mengganti dan menghapus bukti penerimaan lewat detail', function () {
    Storage::fake('local');
    config(['senju.bukti_penerimaan_disk' => 'local']);
    $purchasing = buatPengguna(Peran::PURCHASING);
    $inventory = buatPengguna(Peran::INVENTORY);
    $this->actingAs($inventory);
    $receipt = m3BuatPenerimaan($purchasing, $inventory);
    expect($receipt->bukti_path)->toBeNull();

    $layar = Livewire::actingAs($inventory)
        ->test(GoodsReceiptManager::class)
        ->call('bukaDetail', $receipt->id_gr)
        ->assertSee('Belum ada bukti penerimaan yang diunggah.')
        ->set('buktiDetail', UploadedFile::fake()->createWithContent('faktur-lama.pdf', "%PDF-1.4\nlama"))
        ->call('simpanBuktiDetail')
        ->assertHasNoErrors()
        ->assertSee('faktur-lama.pdf')
        ->assertSee('Unduh Bukti');

    $pathLama = $receipt->fresh()->bukti_path;
    expect($pathLama)->not->toBeNull();
    Storage::disk('local')->assertExists($pathLama);

    $layar->set('buktiDetail', UploadedFile::fake()->createWithContent('faktur-baru.pdf', "%PDF-1.4\nbaru"))
        ->call('simpanBuktiDetail')
        ->assertHasNoErrors()
        ->assertSee('faktur-baru.pdf');

    $setelahGanti = $receipt->fresh();
    expect($setelahGanti->bukti_path)->not->toBe($pathLama);
    expect($setelahGanti->bukti_nama_asli)->toBe('faktur-baru.pdf');
    Storage::disk('local')->assertMissing($pathLama);
    Storage::disk('local')->assertExists($setelahGanti->bukti_path);

    $layar->call('hapusBuktiDetail')
        ->assertHasNoErrors()
        ->assertSee('Belum ada bukti penerimaan yang diunggah.');

    expect($receipt->fresh()->bukti_path)->toBeNull();
    expect($receipt->fresh()->bukti_nama_asli)->toBeNull();
    expect($receipt->fresh()->bukti_mime)->toBeNull();
    expect($receipt->fresh()->bukti_ukuran)->toBeNull();
    Storage::disk('local')->assertMissing($setelahGanti->bukti_path);
});

it('menolak bukti penerimaan dengan format atau ukuran tidak valid di server', function () {
    Storage::fake('local');
    config(['senju.bukti_penerimaan_disk' => 'local']);
    $purchasing = buatPengguna(Peran::PURCHASING);
    $inventory = buatPengguna(Peran::INVENTORY);
    $this->actingAs($inventory);
    $receipt = m3BuatPenerimaan($purchasing, $inventory);

    Livewire::actingAs($inventory)
        ->test(GoodsReceiptManager::class)
        ->call('bukaDetail', $receipt->id_gr)
        ->set('buktiDetail', UploadedFile::fake()->createWithContent('bukti.txt', 'teks biasa'))
        ->call('simpanBuktiDetail')
        ->assertHasErrors('buktiDetail')
        ->assertSee('PDF, JPG, atau PNG');

    Livewire::actingAs($inventory)
        ->test(GoodsReceiptManager::class)
        ->call('bukaDetail', $receipt->id_gr)
        ->set('buktiDetail', UploadedFile::fake()->create('bukti-besar.pdf', 5121, 'application/pdf'))
        ->call('simpanBuktiDetail')
        ->assertHasErrors('buktiDetail')
        ->assertSee('maksimal 5120 KB');

    expect($receipt->fresh()->bukti_path)->toBeNull();
    expect(Storage::disk('local')->allFiles('bukti-penerimaan'))->toBe([]);

    $service = app(ReceiptEvidenceService::class);
    expect(fn () => $service->simpanBukti(
        $receipt,
        UploadedFile::fake()->create('skrip.php', 1, 'application/x-httpd-php'),
        $inventory,
    ))->toThrow(InvalidArgumentException::class);
});

it('membatasi unggah, ganti, dan hapus bukti penerimaan hanya untuk Inventory', function () {
    Storage::fake('local');
    config(['senju.bukti_penerimaan_disk' => 'local']);
    $purchasing = buatPengguna(Peran::PURCHASING);
    $inventory = buatPengguna(Peran::INVENTORY);
    $finance = buatPengguna(Peran::FINANCE);
    $this->actingAs($inventory);
    $receipt = m3BuatPenerimaan($purchasing, $inventory);
    $service = app(ReceiptEvidenceService::class);
    $berkas = UploadedFile::fake()->createWithContent('faktur.pdf', "%PDF-1.4\nisi");
    $service->simpanBukti($receipt, $berkas, $inventory);

    expect(fn () => $service->simpanBukti($receipt, $berkas, $finance))
        ->toThrow(AuthorizationException::class);
    expect(fn () => $service->hapusBukti($receipt, $purchasing))
        ->toThrow(AuthorizationException::class);

    Livewire::actingAs($finance)
        ->test(GoodsReceiptManager::class)
        ->call('bukaDetail', $receipt->id_gr)
        ->assertSee('Unduh Bukti')
        ->assertDontSee('Unggah bukti penerimaan')
        ->assertDontSee('Hapus Bukti')
        ->set('buktiDetail', UploadedFile::fake()->createWithContent('faktur-lain.pdf', "%PDF-1.4\nlain"))
        ->call('simpanBuktiDetail')
        ->assertForbidden();

    Livewire::actingAs($purchasing)
        ->test(GoodsReceiptManager::class)
        ->call('bukaDetail', $receipt->id_gr)
        ->assertDontSee('Unggah bukti penerimaan')
        ->call('hapusBuktiDetail')
        ->assertForbidden();

    expect($receipt->fresh()->bukti_nama_asli)->toBe('faktur.pdf');
});

it('mengunduh bukti penerimaan hanya untuk peran berwenang dan berkas yang ada', function () {
    Storage::fake('local');
    config(['senju.bukti_penerimaan_disk' => 'local']);
    $purchasing = buatPengguna(Peran::PURCHASING);
    $inventory = buatPengguna(Peran::INVENTORY);
    $finance = buatPengguna(Peran::FINANCE);
    $manajer = buatPengguna(Peran::MANAJER_AKUNTANSI);
    $sales = buatPengguna(Peran::SALES);
    $this->actingAs($inventory);
    $receipt = m3BuatPenerimaan($purchasing, $inventory);
    Auth::logout();

    $url = route('pembelian.penerimaan.bukti', $receipt);
    $this->get($url)->assertRedirect(route('login'));

    $this->actingAs($inventory)->get($url)->assertNotFound();

    app(ReceiptEvidenceService::class)->simpanBukti(
        $receipt,
        UploadedFile::fake()->createWithContent('faktur-supplier.pdf', "%PDF-1.4\nisi"),
        $inventory,
    );

    foreach ([$inventory, $purchasing, $finance, $manajer] as $peran) {
        $response = $this->actingAs($peran)->get($url);
        $response->assertOk();
        expect((string) $response->headers->get('content-disposition'))->toContain('faktur-supplier.pdf');
    }

    $this->actingAs($sales)->get($url)->assertForbidden();

    $path = $receipt->fresh()->bukti_path;
    Storage::disk('local')->delete($path);
    $this->actingAs($inventory)->get($url)->assertNotFound();
});
