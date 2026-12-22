<?php

use App\Enums\Peran;
use App\Enums\StatusOpname;
use App\Enums\TipeMutasi;
use App\Models\Item;
use App\Models\StockMovement;
use App\Models\Warehouse;
use App\Services\InventoryService;
use App\Services\OpnameService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

it('memposting otomatis opname dengan selisih 1 persen', function () {
    $inventory = buatPengguna(Peran::INVENTORY);
    $this->actingAs($inventory);

    $item = Item::factory()->create([
        'nama' => 'Salmon Norwegia',
        'satuan_beli' => 'kg',
        'satuan_pakai' => 'g',
        'konversi' => '1000.000',
        'stok_min' => '2000.000',
    ]);
    $warehouse = Warehouse::factory()->create(['nama' => 'Chiller Seafood']);
    $batch = buatBatchStok($item, $warehouse, '100.000', '400000.00');

    $service = app(OpnameService::class);
    $opname = $service->mulai([
        'tgl' => now()->toDateString(),
        'id_warehouse' => $warehouse->id_warehouse,
        'id_user' => $inventory->id_user,
    ]);

    expect($opname->status)->toBe(StatusOpname::DRAFT);
    expect($opname->items)->toHaveCount(1);
    $baris = $opname->items->first();
    expect(bccomp((string) $baris->qty_sistem, '100', 3))->toBe(0);
    expect(bccomp((string) $baris->qty_fisik, '100', 3))->toBe(0);

    $service->simpanDraft($opname, [$baris->id_opname_item => '99']);
    $barisSetelah = $opname->fresh('items')->items->first();
    expect(bccomp((string) $barisSetelah->selisih, '-1', 3))->toBe(0);
    expect(bccomp((string) $barisSetelah->nilai_selisih, '-400000', 2))->toBe(0);

    $selesai = $service->ajukan($opname->fresh());

    expect($selesai->status)->toBe(StatusOpname::SELESAI);
    expect($selesai->id_approver)->toBeNull();
    expect(bccomp(app(InventoryService::class)->saldoBatch($warehouse->id_warehouse, $batch->id_batch), '99', 3))->toBe(0);

    $movement = StockMovement::query()->where('tipe_mutasi', TipeMutasi::OPNAME_ADJ->value)->firstOrFail();
    expect($movement->ref_tipe)->toBe('OPNAME');
    expect($movement->ref_id)->toBe($opname->id_opname);
    expect(bccomp((string) $movement->qty, '-1', 3))->toBe(0);
    expect(bccomp((string) $movement->nilai, '-400000', 2))->toBe(0);
});

it('menahan opname dengan selisih 5 persen menunggu persetujuan Manajer Accounting', function () {
    $inventory = buatPengguna(Peran::INVENTORY);
    $manajer = buatPengguna(Peran::MANAJER_AKUNTANSI);
    $this->actingAs($inventory);

    $item = Item::factory()->create(['nama' => 'Tuna Bluefin', 'satuan_beli' => 'kg']);
    $warehouse = Warehouse::factory()->create(['nama' => 'Chiller Seafood']);
    $batch = buatBatchStok($item, $warehouse, '100.000', '650000.00');

    $service = app(OpnameService::class);
    $opname = $service->mulai([
        'tgl' => now()->toDateString(),
        'id_warehouse' => $warehouse->id_warehouse,
        'id_user' => $inventory->id_user,
    ]);
    $baris = $opname->items->first();

    $service->simpanDraft($opname, [$baris->id_opname_item => '95']);
    $menunggu = $service->ajukan($opname->fresh());

    expect($menunggu->status)->toBe(StatusOpname::MENUNGGU_APPROVAL);
    expect(StockMovement::query()->count())->toBe(0);
    expect(bccomp(app(InventoryService::class)->saldoBatch($warehouse->id_warehouse, $batch->id_batch), '100', 3))->toBe(0);

    expect(fn () => $service->setujui($menunggu, $inventory))
        ->toThrow(AuthorizationException::class, 'Hanya Manajer Accounting');

    $this->actingAs($manajer);
    $disetujui = $service->setujui($menunggu->fresh());

    expect($disetujui->status)->toBe(StatusOpname::SELESAI);
    expect($disetujui->id_approver)->toBe($manajer->id_user);
    expect(bccomp(app(InventoryService::class)->saldoBatch($warehouse->id_warehouse, $batch->id_batch), '95', 3))->toBe(0);

    $movement = StockMovement::query()->where('tipe_mutasi', TipeMutasi::OPNAME_ADJ->value)->firstOrFail();
    expect(bccomp((string) $movement->qty, '-5', 3))->toBe(0);
    expect(bccomp((string) $movement->nilai, '-3250000', 2))->toBe(0);
});

it('mengembalikan opname yang ditolak ke draf untuk dihitung ulang', function () {
    $inventory = buatPengguna(Peran::INVENTORY);
    $manajer = buatPengguna(Peran::MANAJER_AKUNTANSI);
    $this->actingAs($inventory);

    $item = Item::factory()->create(['satuan_beli' => 'kg']);
    $warehouse = Warehouse::factory()->create();
    $batch = buatBatchStok($item, $warehouse, '100.000', '400000.00');

    $service = app(OpnameService::class);
    $opname = $service->mulai([
        'tgl' => now()->toDateString(),
        'id_warehouse' => $warehouse->id_warehouse,
        'id_user' => $inventory->id_user,
    ]);
    $baris = $opname->items->first();
    $service->simpanDraft($opname, [$baris->id_opname_item => '95']);
    $menunggu = $service->ajukan($opname->fresh());

    expect(fn () => $service->tolak($menunggu, $inventory))
        ->toThrow(AuthorizationException::class, 'Hanya Manajer Accounting');

    $this->actingAs($manajer);
    $ditolak = $service->tolak($menunggu->fresh());
    expect($ditolak->status)->toBe(StatusOpname::DRAFT);
    expect($ditolak->id_approver)->toBeNull();
    expect(bccomp(app(InventoryService::class)->saldoBatch($warehouse->id_warehouse, $batch->id_batch), '100', 3))->toBe(0);

    $this->actingAs($inventory);
    $service->simpanDraft($ditolak, [$baris->id_opname_item => '99']);
    $selesai = $service->ajukan($ditolak->fresh());

    expect($selesai->status)->toBe(StatusOpname::SELESAI);
    expect(bccomp(app(InventoryService::class)->saldoBatch($warehouse->id_warehouse, $batch->id_batch), '99', 3))->toBe(0);
});

it('memposting selisih lebih setelah persetujuan Manajer Accounting', function () {
    $inventory = buatPengguna(Peran::INVENTORY);
    $manajer = buatPengguna(Peran::MANAJER_AKUNTANSI);
    $this->actingAs($inventory);

    $item = Item::factory()->create(['satuan_beli' => 'kg']);
    $warehouse = Warehouse::factory()->create();
    $batch = buatBatchStok($item, $warehouse, '2.000', '400000.00');

    $service = app(OpnameService::class);
    $opname = $service->mulai([
        'tgl' => now()->toDateString(),
        'id_warehouse' => $warehouse->id_warehouse,
        'id_user' => $inventory->id_user,
    ]);
    $baris = $opname->items->first();
    $service->simpanDraft($opname, [$baris->id_opname_item => '3']);
    $menunggu = $service->ajukan($opname->fresh());

    expect($menunggu->status)->toBe(StatusOpname::MENUNGGU_APPROVAL);
    expect(bccomp((string) $menunggu->items->first()->nilai_selisih, '400000', 2))->toBe(0);
    expect(bccomp(app(InventoryService::class)->saldoBatch($warehouse->id_warehouse, $batch->id_batch), '2', 3))->toBe(0);

    $this->actingAs($manajer);
    $selesai = $service->setujui($menunggu);

    expect($selesai->status)->toBe(StatusOpname::SELESAI);
    expect(bccomp(app(InventoryService::class)->saldoBatch($warehouse->id_warehouse, $batch->id_batch), '3', 3))->toBe(0);

    $movement = StockMovement::query()->where('tipe_mutasi', TipeMutasi::OPNAME_ADJ->value)->firstOrFail();
    expect(bccomp((string) $movement->qty, '1', 3))->toBe(0);
    expect(bccomp((string) $movement->nilai, '400000', 2))->toBe(0);
});

it('menolak posting opname bila periode sudah ditutup', function () {
    $inventory = buatPengguna(Peran::INVENTORY);
    $this->actingAs($inventory);

    $item = Item::factory()->create(['satuan_beli' => 'kg']);
    $warehouse = Warehouse::factory()->create();
    $batch = buatBatchStok($item, $warehouse, '100.000');

    $service = app(OpnameService::class);
    $opname = $service->mulai([
        'tgl' => now()->toDateString(),
        'id_warehouse' => $warehouse->id_warehouse,
        'id_user' => $inventory->id_user,
    ]);
    $baris = $opname->items->first();
    $service->simpanDraft($opname, [$baris->id_opname_item => '99']);

    DB::table('periods')->insert([
        'bulan' => now()->month,
        'tahun' => now()->year,
        'status' => 'TUTUP',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    expect(fn () => $service->ajukan($opname->fresh()))
        ->toThrow(DomainException::class, 'sudah ditutup');

    expect($opname->fresh()->status)->toBe(StatusOpname::DRAFT);
    expect(bccomp(app(InventoryService::class)->saldoBatch($warehouse->id_warehouse, $batch->id_batch), '100', 3))->toBe(0);
    expect(StockMovement::query()->count())->toBe(0);
});

it('menolak hapus opname dan membatalkan seluruh posting bila gagal di tengah', function () {
    $inventory = buatPengguna(Peran::INVENTORY);
    $this->actingAs($inventory);

    $item = Item::factory()->create(['satuan_beli' => 'kg']);
    $warehouse = Warehouse::factory()->create();
    $batch = buatBatchStok($item, $warehouse, '100.000');

    $service = app(OpnameService::class);
    $opname = $service->mulai([
        'tgl' => now()->toDateString(),
        'id_warehouse' => $warehouse->id_warehouse,
        'id_user' => $inventory->id_user,
    ]);
    $baris = $opname->items->first();
    $service->simpanDraft($opname, [$baris->id_opname_item => '99']);

    expect(fn () => $opname->delete())->toThrow(LogicException::class, 'tidak dapat dihapus');

    DB::listen(function ($query) {
        if (str_contains($query->sql, 'insert into') && str_contains($query->sql, 'stock_movements')) {
            throw new RuntimeException('gagal di tengah posting opname');
        }
    });

    expect(fn () => $service->ajukan($opname->fresh()))
        ->toThrow(RuntimeException::class, 'gagal di tengah posting opname');

    expect($opname->fresh()->status)->toBe(StatusOpname::DRAFT);
    expect(bccomp(app(InventoryService::class)->saldoBatch($warehouse->id_warehouse, $batch->id_batch), '100', 3))->toBe(0);
    expect(StockMovement::query()->count())->toBe(0);
});
