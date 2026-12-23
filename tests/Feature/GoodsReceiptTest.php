<?php

use App\Enums\Peran;
use App\Enums\PeriodeStatus;
use App\Enums\StatusBayar;
use App\Enums\StatusPo;
use App\Enums\TipeMutasi;
use App\Livewire\Pembelian\GoodsReceiptManager;
use App\Models\AuditLog;
use App\Models\Batch;
use App\Models\GoodsReceipt;
use App\Models\GrItem;
use App\Models\Item;
use App\Models\Period;
use App\Models\PurchaseOrder;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\PurchasingService;
use App\Services\ReceivingService;
use Illuminate\Support\Facades\DB;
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

it('menolak qty diterima melebihi sisa PO tanpa mengubah data', function () {
    $purchasing = buatPengguna(Peran::PURCHASING);
    $inventory = buatPengguna(Peran::INVENTORY);
    [$po, $item] = m3PoSiapTerima($purchasing);
    $warehouse = Warehouse::factory()->create();
    $this->actingAs($inventory);
    $service = app(ReceivingService::class);

    expect(fn () => $service->simpanPenerimaan(
        m3PayloadTerima($po, $warehouse, $item, ['qty_diterima' => '6'])
    ))->toThrow(DomainException::class, 'melebihi sisa PO');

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

    $service->simpanPenerimaan(
        m3PayloadTerima($po, $warehouse, $item, ['qty_diterima' => '3', 'no_batch' => 'SAL-001'])
    );

    expect(fn () => $service->simpanPenerimaan(
        m3PayloadTerima($po, $warehouse, $item, ['qty_diterima' => '3', 'no_batch' => 'SAL-002'])
    ))->toThrow(DomainException::class, 'melebihi sisa PO');

    expect(GoodsReceipt::query()->count())->toBe(1);
    expect($po->fresh()->status)->toBe(StatusPo::SEBAGIAN);
    expect(bccomp((string) DB::table('stock_balances')->sum('qty'), '3', 3))->toBe(0);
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
