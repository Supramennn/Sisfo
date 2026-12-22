<?php

use App\Enums\Peran;
use App\Enums\StatusPo;
use App\Livewire\Pembelian\GoodsReceiptManager;
use App\Livewire\Pembelian\PurchaseOrderManager;
use App\Models\AuditLog;
use App\Models\GoodsReceipt;
use App\Models\Item;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\User;
use App\Services\PurchasingService;
use Livewire\Livewire;

function m3PoBaru(User $purchasing, array $itemAtribut = [], array $baris = [], array $data = []): PurchaseOrder
{
    $supplier = Supplier::factory()->create();
    $item = Item::factory()->create(array_merge([
        'nama' => 'Salmon Norwegia',
        'harga_beli_terakhir' => '380000.00',
    ], $itemAtribut));

    return app(PurchasingService::class)->simpanDraft(array_merge([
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
}

it('membuat draf PO lewat layar dengan harga acuan dan total tanpa mengubah harga beli terakhir', function () {
    $purchasing = buatPengguna(Peran::PURCHASING);
    $supplier = Supplier::factory()->create(['nama' => 'CV Samudra Segar']);
    $item = Item::factory()->create([
        'kode' => 'SJ-SLM-01',
        'nama' => 'Salmon Norwegia',
        'harga_beli_terakhir' => '380000.00',
    ]);

    Livewire::actingAs($purchasing)
        ->test(PurchaseOrderManager::class)
        ->assertSee('Purchase Order')
        ->call('bukaForm')
        ->assertSee('Buat Purchase Order')
        ->set('id_supplier', (string) $supplier->id_supplier)
        ->set('tgl_po', '2026-12-22')
        ->set('tgl_dibutuhkan', '2026-12-23')
        ->set('items.0.id_item', (string) $item->id_item)
        ->call('pilihItem', 0)
        ->assertSee('Harga acuan Rp380.000')
        ->set('items.0.qty', '2')
        ->set('items.0.harga', '410000')
        ->assertSee('Rp820.000')
        ->call('simpanDraft')
        ->assertHasNoErrors()
        ->assertSee('PO-0001');

    $po = PurchaseOrder::query()->firstOrFail();
    expect($po->no_po)->toBe('PO-0001');
    expect($po->status)->toBe(StatusPo::DRAFT);
    expect(bccomp((string) $po->total, '820000', 2))->toBe(0);
    expect($po->items)->toHaveCount(1);
    expect(bccomp((string) $item->fresh()->harga_beli_terakhir, '380000', 2))->toBe(0);
    expect(AuditLog::query()->where('tabel', 'purchase_orders')->where('aksi', 'CREATE')->count())->toBe(1);
});

it('mengunci PO setelah dikirim dan menolak perubahan pada PO terkirim', function () {
    $purchasing = buatPengguna(Peran::PURCHASING);
    $po = m3PoBaru($purchasing);

    Livewire::actingAs($purchasing)
        ->test(PurchaseOrderManager::class)
        ->call('kirim', $po->id_po)
        ->assertHasNoErrors();

    expect($po->fresh()->status)->toBe(StatusPo::DIKIRIM);
    expect(AuditLog::query()
        ->where('tabel', 'purchase_orders')
        ->where('id_record', $po->id_po)
        ->where('aksi', 'UPDATE')
        ->count())->toBe(1);

    Livewire::actingAs($purchasing)
        ->test(PurchaseOrderManager::class)
        ->call('edit', $po->id_po)
        ->assertForbidden();

    $service = app(PurchasingService::class);

    expect(fn () => $service->simpanDraft([
        'id_supplier' => $po->id_supplier,
        'id_user' => $purchasing->id_user,
        'tgl_po' => '2026-12-22',
        'tgl_dibutuhkan' => '2026-12-23',
        'items' => [[
            'id_item' => $po->items()->first()->id_item,
            'qty' => '1',
            'harga' => '100000',
        ]],
    ], $po->fresh()))->toThrow(DomainException::class, 'tidak dapat diubah');

    expect(fn () => $service->kirim($po->fresh()))
        ->toThrow(DomainException::class, 'Hanya PO berstatus DRAFT');

    expect($po->fresh()->items()->count())->toBe(1);
    expect(bccomp((string) $po->fresh()->items()->first()->qty, '5', 3))->toBe(0);
});

it('memperbarui draf tanpa mengganti nomor PO dan membatalkan PO yang belum diterima', function () {
    $purchasing = buatPengguna(Peran::PURCHASING);
    $po = m3PoBaru($purchasing);
    $item = Item::query()->firstOrFail();

    $updated = app(PurchasingService::class)->simpanDraft([
        'id_supplier' => $po->id_supplier,
        'id_user' => $purchasing->id_user,
        'tgl_po' => '2026-12-22',
        'tgl_dibutuhkan' => '2026-12-24',
        'items' => [[
            'id_item' => $item->id_item,
            'qty' => '2',
            'harga' => '500000',
        ]],
    ], $po);

    expect($updated->no_po)->toBe($po->no_po);
    expect($updated->id_po)->toBe($po->id_po);
    expect(bccomp((string) $updated->total, '1000000', 2))->toBe(0);
    expect($updated->items()->count())->toBe(1);

    Livewire::actingAs($purchasing)
        ->test(PurchaseOrderManager::class)
        ->call('batalkan', $po->id_po)
        ->assertHasNoErrors();

    expect($po->fresh()->status)->toBe(StatusPo::BATAL);

    $po2 = m3PoBaru($purchasing);
    app(PurchasingService::class)->kirim($po2);
    GoodsReceipt::factory()->create(['id_po' => $po2->id_po]);

    expect(fn () => app(PurchasingService::class)->batalkan($po2->fresh()))
        ->toThrow(DomainException::class, 'sudah memiliki penerimaan');
    expect($po2->fresh()->status)->toBe(StatusPo::DIKIRIM);
});

it('menolak penghapusan dokumen PO', function () {
    $purchasing = buatPengguna(Peran::PURCHASING);
    $po = m3PoBaru($purchasing);

    expect(fn () => $po->delete())->toThrow(LogicException::class);
    expect(PurchaseOrder::query()->whereKey($po->id_po)->exists())->toBeTrue();
});

it('memvalidasi input PO di server', function () {
    $purchasing = buatPengguna(Peran::PURCHASING);
    $supplier = Supplier::factory()->create();
    $item = Item::factory()->create();

    Livewire::actingAs($purchasing)
        ->test(PurchaseOrderManager::class)
        ->call('bukaForm')
        ->set('tgl_po', '')
        ->set('tgl_dibutuhkan', '')
        ->call('simpanDraft')
        ->assertHasErrors(['id_supplier', 'tgl_po', 'tgl_dibutuhkan']);

    Livewire::actingAs($purchasing)
        ->test(PurchaseOrderManager::class)
        ->call('bukaForm')
        ->set('id_supplier', (string) $supplier->id_supplier)
        ->set('tgl_po', '2026-12-22')
        ->set('tgl_dibutuhkan', '2026-12-23')
        ->set('items.0.id_item', (string) $item->id_item)
        ->set('items.0.qty', '0')
        ->set('items.0.harga', '0')
        ->call('simpanDraft')
        ->assertHasErrors(['items.0.qty', 'items.0.harga']);

    Livewire::actingAs($purchasing)
        ->test(PurchaseOrderManager::class)
        ->call('bukaForm')
        ->set('id_supplier', (string) $supplier->id_supplier)
        ->set('tgl_po', '2026-12-22')
        ->set('tgl_dibutuhkan', '2026-12-21')
        ->set('items.0.id_item', (string) $item->id_item)
        ->set('items.0.qty', '1')
        ->set('items.0.harga', '1000')
        ->call('simpanDraft')
        ->assertHasErrors('tgl_dibutuhkan');

    Livewire::actingAs($purchasing)
        ->test(PurchaseOrderManager::class)
        ->call('bukaForm')
        ->set('id_supplier', (string) $supplier->id_supplier)
        ->set('tgl_po', '2026-12-22')
        ->set('tgl_dibutuhkan', '2026-12-23')
        ->set('items.0.id_item', (string) $item->id_item)
        ->set('items.0.qty', '1')
        ->set('items.0.harga', '1000')
        ->call('tambahBaris')
        ->set('items.1.id_item', (string) $item->id_item)
        ->set('items.1.qty', '1')
        ->set('items.1.harga', '1000')
        ->call('simpanDraft')
        ->assertHasErrors('items.1.id_item');

    expect(PurchaseOrder::query()->count())->toBe(0);
});

it('menampilkan daftar PO dengan filter status dan paginasi 25 baris', function () {
    $purchasing = buatPengguna(Peran::PURCHASING);
    PurchaseOrder::factory()->count(26)->create(['status' => StatusPo::DIKIRIM]);
    PurchaseOrder::factory()->create(['no_po' => 'PO-9002', 'status' => StatusPo::DIKIRIM]);
    PurchaseOrder::factory()->create(['no_po' => 'PO-9001', 'status' => StatusPo::DRAFT]);

    Livewire::actingAs($purchasing)
        ->test(PurchaseOrderManager::class)
        ->assertSee('Menampilkan 1 sampai 25 dari 28 data')
        ->call('setPage', 2)
        ->assertSee('Menampilkan 26 sampai 28 dari 28 data')
        ->set('filterStatus', StatusPo::DRAFT->value)
        ->assertSee('PO-9001')
        ->assertDontSee('PO-9002');
});

it('membatasi portal pembelian sesuai peran dan menampilkan kartu PO terbuka', function () {
    $purchasing = buatPengguna(Peran::PURCHASING);
    $inventory = buatPengguna(Peran::INVENTORY);
    $sales = buatPengguna(Peran::SALES);

    $terkirim = m3PoBaru($purchasing);
    app(PurchasingService::class)->kirim($terkirim);
    PurchaseOrder::factory()->create(['status' => StatusPo::SEBAGIAN]);
    PurchaseOrder::factory()->create(['status' => StatusPo::DRAFT]);

    $this->actingAs($sales)->get('/pembelian/po')->assertForbidden();
    $this->actingAs($sales)->get('/pembelian/penerimaan')->assertForbidden();
    $this->actingAs($sales)->get('/dashboard')->assertOk()
        ->assertDontSee('Purchase Order')
        ->assertDontSee('Penerimaan Barang')
        ->assertDontSee('PO terbuka');

    $this->actingAs($inventory)->get('/pembelian/po')->assertOk()->assertDontSee('Buat PO');
    $this->actingAs($inventory)->get('/dashboard')->assertOk()->assertSee('PO terbuka');
    Livewire::actingAs($inventory)
        ->test(PurchaseOrderManager::class)
        ->call('bukaForm')
        ->assertForbidden();

    $this->actingAs($purchasing)->get('/pembelian/po')->assertOk()->assertSee('Buat PO');
    $this->actingAs($purchasing)->get('/pembelian/penerimaan')->assertOk()->assertDontSee('Catat Penerimaan');
    $this->actingAs($purchasing)->get('/dashboard')->assertOk()->assertSee('PO terbuka');

    Livewire::actingAs($purchasing)
        ->test(GoodsReceiptManager::class)
        ->call('bukaForm')
        ->assertForbidden();
});
