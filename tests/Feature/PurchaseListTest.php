<?php

use App\Enums\Peran;
use App\Enums\StatusPo;
use App\Enums\StatusPurchaseList;
use App\Livewire\Pembelian\PoAnalysis;
use App\Livewire\Pembelian\PoPosting;
use App\Livewire\Pembelian\PurchaseListManager;
use App\Livewire\Pembelian\ReportPo;
use App\Livewire\Pembelian\ReportPurchaseAging;
use App\Models\GoodsReceipt;
use App\Models\GrItem;
use App\Models\Item;
use App\Models\PurchaseList;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\User;
use App\Services\PurchaseListService;
use App\Services\PurchasingService;
use Livewire\Livewire;

function dataPurchaseList(User $user, Supplier $supplier, Item $item, array $ganti = []): array
{
    return array_merge([
        'id_supplier' => (string) $supplier->id_supplier,
        'id_user' => $user->id_user,
        'tgl' => '2026-12-22',
        'catatan' => 'Pesanan mingguan',
        'items' => [[
            'id_item' => (string) $item->id_item,
            'qty' => '2',
            'harga' => '410000',
            'catatan' => 'Segar',
        ]],
    ], $ganti);
}

it('membuat, preview, edit, dan posting purchase list menjadi PO', function () {
    $purchasing = buatPengguna(Peran::PURCHASING);
    $supplier = Supplier::factory()->create(['nama' => 'CV Samudra Segar']);
    $item = Item::factory()->create([
        'kode' => 'SJ-SLM-01',
        'nama' => 'Salmon Norwegia',
        'harga_beli_terakhir' => '380000.00',
    ]);

    Livewire::actingAs($purchasing)
        ->test(PurchaseListManager::class)
        ->assertSee('Purchase List')
        ->call('bukaForm')
        ->set('id_supplier', (string) $supplier->id_supplier)
        ->set('tgl', '2026-12-22')
        ->set('catatan', 'Pesanan mingguan')
        ->set('items.0.id_item', (string) $item->id_item)
        ->call('pilihItem', 0)
        ->set('items.0.qty', '2')
        ->set('items.0.harga', '410000')
        ->call('pratinjauForm')
        ->assertSee('Preview Purchase List')
        ->assertSee('Rp820.000')
        ->call('kembaliKeForm')
        ->call('simpanDraft')
        ->assertHasNoErrors()
        ->assertSee('PL-0001');

    $list = PurchaseList::query()->firstOrFail();
    expect($list->no_list)->toBe('PL-0001');
    expect($list->status)->toBe(StatusPurchaseList::DRAFT);
    expect(bccomp((string) $list->total, '820000', 2))->toBe(0);
    expect($list->items)->toHaveCount(1);

    Livewire::actingAs($purchasing)
        ->test(PurchaseListManager::class)
        ->call('edit', $list->id_purchase_list)
        ->set('items.0.qty', '3')
        ->call('simpanDraft')
        ->assertHasNoErrors();

    $list->refresh();
    expect($list->no_list)->toBe('PL-0001');
    expect(bccomp((string) $list->total, '1230000', 2))->toBe(0);

    Livewire::actingAs($purchasing)
        ->test(PurchaseListManager::class)
        ->call('pratinjau', $list->id_purchase_list)
        ->assertSee('Preview PL-0001')
        ->call('posting', $list->id_purchase_list)
        ->assertHasNoErrors();

    $list->refresh();
    expect($list->status)->toBe(StatusPurchaseList::POSTED);
    expect($list->id_po)->not->toBeNull();
    expect($list->tgl_posting)->not->toBeNull();

    $po = PurchaseOrder::query()->findOrFail($list->id_po);
    expect($po->status)->toBe(StatusPo::DRAFT);
    expect($po->no_po)->toBe('PO-0001');
    expect(bccomp((string) $po->total, '1230000', 2))->toBe(0);
    expect($po->items)->toHaveCount(1);
    expect(bccomp((string) $item->fresh()->harga_beli_terakhir, '380000', 2))->toBe(0);

    expect(fn () => $list->delete())->toThrow(LogicException::class);
});

it('menolak perubahan dan posting ganda purchase list yang sudah posted', function () {
    $purchasing = buatPengguna(Peran::PURCHASING);
    $supplier = Supplier::factory()->create();
    $item = Item::factory()->create();
    $service = app(PurchaseListService::class);

    $list = $service->simpanDraft(dataPurchaseList($purchasing, $supplier, $item));
    $service->posting($list);

    expect(fn () => $service->posting($list->fresh()))
        ->toThrow(DomainException::class, 'Hanya purchase list berstatus DRAFT');
});

it('menolak purchase list tanpa item dan melindungi akses peran', function () {
    $purchasing = buatPengguna(Peran::PURCHASING);
    $inventory = buatPengguna(Peran::INVENTORY);
    $supplier = Supplier::factory()->create();
    $item = Item::factory()->create();

    $service = app(PurchaseListService::class);

    expect(fn () => $service->simpanDraft(dataPurchaseList($purchasing, $supplier, $item, ['items' => []])))
        ->toThrow(InvalidArgumentException::class);

    $this->actingAs($inventory)->get('/pembelian/purchase-list')->assertForbidden();
    $this->actingAs($purchasing)->get('/pembelian/purchase-list')->assertOk()->assertSee('Purchase List');
});

it('menampilkan PO Analysis, PO Posting, Report PO, dan Report Purchase Aging', function () {
    $purchasing = buatPengguna(Peran::PURCHASING);
    $supplier = Supplier::factory()->create(['nama' => 'PT Nusantara Laut', 'termin_hari' => 30]);
    $item = Item::factory()->create(['nama' => 'Tuna Bluefin', 'satuan_beli' => 'kg']);

    $po = app(PurchasingService::class)->simpanDraft([
        'id_supplier' => $supplier->id_supplier,
        'id_user' => $purchasing->id_user,
        'tgl_po' => '2026-12-20',
        'tgl_dibutuhkan' => '2026-12-21',
        'items' => [[
            'id_item' => $item->id_item,
            'qty' => '5',
            'harga' => '650000',
        ]],
    ]);

    Livewire::actingAs($purchasing)
        ->test(PoPosting::class)
        ->assertSee('PO Posting')
        ->assertSee($po->no_po)
        ->call('posting', $po->id_po)
        ->assertHasNoErrors();

    expect($po->fresh()->status)->toBe(StatusPo::DIKIRIM);

    Livewire::actingAs($purchasing)
        ->test(PoAnalysis::class)
        ->assertSee('PO Analysis')
        ->assertSee($po->no_po)
        ->assertSee('Tuna Bluefin')
        ->set('id_supplier', (string) $supplier->id_supplier)
        ->assertSee('Tuna Bluefin');

    Livewire::actingAs($purchasing)
        ->test(ReportPo::class)
        ->assertSee('Report PO')
        ->assertSee($po->no_po);

    $gr = GoodsReceipt::factory()->create([
        'id_po' => $po->id_po,
        'tgl_terima' => now()->toDateString(),
    ]);
    GrItem::factory()->create([
        'id_gr' => $gr->id_gr,
        'id_item' => $item->id_item,
        'qty_diterima' => '2.000',
        'harga_satuan' => '650000.00',
    ]);

    Livewire::actingAs($purchasing)
        ->test(ReportPurchaseAging::class)
        ->assertSee('Report Purchase Aging')
        ->assertSee('Ringkasan per supplier')
        ->assertSee($gr->no_gr)
        ->assertSee('Belum jatuh tempo');
});

it('menolak Inventory dan Sales membuka laporan pembelian', function () {
    $purchasing = buatPengguna(Peran::PURCHASING);
    $inventory = buatPengguna(Peran::INVENTORY);
    $sales = buatPengguna(Peran::SALES);

    foreach ([$inventory, $sales] as $pengguna) {
        foreach (['/pembelian/po-analysis', '/pembelian/report-po', '/pembelian/purchase-aging', '/pembelian/po-posting'] as $url) {
            $this->actingAs($pengguna)->get($url)->assertForbidden();
        }
    }

    foreach (['/pembelian/po-analysis', '/pembelian/report-po', '/pembelian/purchase-aging', '/pembelian/po-posting'] as $url) {
        $this->actingAs($purchasing)->get($url)->assertOk();
    }
});
