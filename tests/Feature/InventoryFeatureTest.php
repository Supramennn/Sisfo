<?php

use App\Enums\Peran;
use App\Enums\StatusOpname;
use App\Enums\TipeMutasi;
use App\Livewire\Master\MeasurementManager;
use App\Livewire\Stok\OpnameList;
use App\Livewire\Stok\OpnamePosting;
use App\Models\Item;
use App\Models\Measurement;
use App\Models\Opname;
use App\Models\StockMovement;
use App\Models\Warehouse;
use App\Services\StockReportService;
use Livewire\Livewire;

it('mengelola master Measurement dan menolak hapus yang dipakai item', function () {
    $inventory = buatPengguna(Peran::INVENTORY);

    Livewire::actingAs($inventory)
        ->test(MeasurementManager::class)
        ->assertSee('Measurement')
        ->call('bukaForm')
        ->set('kode', 'kg')
        ->set('nama', 'Kilogram')
        ->set('simbol', 'kg')
        ->set('deskripsi', 'Satuan berat')
        ->call('simpan')
        ->assertHasNoErrors();

    $measurement = Measurement::query()->firstOrFail();
    expect($measurement->kode)->toBe('KG');

    Item::factory()->create([
        'satuan_beli' => 'kg',
        'id_satuan_beli' => $measurement->id_measurement,
    ]);

    Livewire::actingAs($inventory)
        ->test(MeasurementManager::class)
        ->call('hapus', $measurement->id_measurement)
        ->assertHasErrors('measurement');

    expect(Measurement::query()->find($measurement->id_measurement))->not->toBeNull();
});

it('menghitung opening, qty in, qty stock, dan qty out pada Stock Opname List', function () {
    $inventory = buatPengguna(Peran::INVENTORY);
    $item = Item::factory()->create(['nama' => 'Hamachi', 'satuan_beli' => 'kg']);
    $warehouse = Warehouse::factory()->create(['nama' => 'Chiller Seafood']);
    $batch = buatBatchStok($item, $warehouse, '50.000', '520000.00');

    $catat = function (string $tgl, string $qty, TipeMutasi $tipe) use ($item, $batch, $warehouse) {
        return StockMovement::create([
            'tgl' => $tgl,
            'id_item' => $item->id_item,
            'id_batch' => $batch->id_batch,
            'id_warehouse' => $warehouse->id_warehouse,
            'tipe_mutasi' => $tipe->value,
            'qty' => $qty,
            'nilai' => '0.00',
            'ref_tipe' => 'TEST',
            'ref_id' => 1,
        ]);
    };

    $catat('2026-12-05', '10.000', TipeMutasi::GR);
    $catat('2026-12-12', '5.000', TipeMutasi::GR);
    $catat('2026-12-15', '-3.000', TipeMutasi::SALE);

    $data = app(StockReportService::class)->laporanOpname([
        'id_warehouse' => $warehouse->id_warehouse,
        'dari' => '2026-12-10',
        'sampai' => '2026-12-20',
    ]);

    $row = collect($data['rows'])->firstWhere('id_item', $item->id_item);
    expect($row)->not->toBeNull();
    expect(bccomp($row['opening'], '10', 3))->toBe(0);
    expect(bccomp($row['in'], '5', 3))->toBe(0);
    expect(bccomp($row['out'], '3', 3))->toBe(0);
    expect(bccomp($row['stock'], '12', 3))->toBe(0);

    Livewire::actingAs($inventory)
        ->test(OpnameList::class)
        ->set('id_warehouse', (string) $warehouse->id_warehouse)
        ->set('dari', '2026-12-10')
        ->set('sampai', '2026-12-20')
        ->assertSee('Stock Opname List')
        ->assertSee('Hamachi')
        ->assertSee('Opening Qty')
        ->assertSee('10 kg')
        ->assertSee('12 kg')
        ->call('pilihDetail', $item->id_item, $warehouse->id_warehouse)
        ->assertSee('Hamachi di Chiller Seafood');
});

it('menyetujui dan memposting opname berstatus menunggu approval lewat Stock Opname Posting', function () {
    $inventory = buatPengguna(Peran::INVENTORY);
    $manajer = buatPengguna(Peran::MANAJER_AKUNTANSI);
    $item = Item::factory()->create(['nama' => 'Salmon Norwegia', 'satuan_beli' => 'kg']);
    $warehouse = Warehouse::factory()->create();
    buatBatchStok($item, $warehouse, '10.000', '400000.00', now()->addDays(3)->toDateString());

    $opname = Opname::factory()->create([
        'no_opname' => 'OPN-0001',
        'tgl' => now()->toDateString(),
        'id_warehouse' => $warehouse->id_warehouse,
        'id_user' => $inventory->id_user,
        'status' => StatusOpname::MENUNGGU_APPROVAL,
    ]);

    $opname->items()->create([
        'id_item' => $item->id_item,
        'qty_sistem' => '10.000',
        'qty_fisik' => '9.000',
        'selisih' => '-1.000',
        'nilai_selisih' => '-400000.00',
    ]);

    Livewire::actingAs($inventory)
        ->test(OpnamePosting::class)
        ->assertSee('Stock Opname Posting')
        ->assertSee('OPN-0001');

    Livewire::actingAs($manajer)
        ->test(OpnamePosting::class)
        ->call('setujui', $opname->id_opname)
        ->assertHasNoErrors();

    $opname->refresh();
    expect($opname->status)->toBe(StatusOpname::SELESAI);
    expect($opname->id_approver)->toBe($manajer->id_user);
    expect($opname->tgl_posting)->not->toBeNull();
    expect(StockMovement::query()->where('tipe_mutasi', TipeMutasi::OPNAME_ADJ->value)->count())->toBe(1);
});
