<?php

use App\Enums\JenisWaste;
use App\Enums\Peran;
use App\Enums\TipeMutasi;
use App\Models\AuditLog;
use App\Models\Item;
use App\Models\StockMovement;
use App\Models\Warehouse;
use App\Models\Waste;
use App\Models\WasteItem;
use App\Services\InventoryService;
use App\Services\WasteService;
use Illuminate\Support\Facades\DB;

it('mencatat waste, mengurangi stok batch, dan menyimpan nilai kerugian', function () {
    $inventory = buatPengguna(Peran::INVENTORY);
    $this->actingAs($inventory);

    $item = Item::factory()->create(['nama' => 'Salmon Norwegia', 'satuan_beli' => 'kg']);
    $warehouse = Warehouse::factory()->create(['nama' => 'Chiller Seafood']);
    $batch = buatBatchStok($item, $warehouse, '5.000', '400000.00');

    $waste = app(WasteService::class)->catat([
        'tgl' => now()->toDateString(),
        'id_warehouse' => $warehouse->id_warehouse,
        'catatan' => 'Sisa trimming fillet',
        'items' => [[
            'id_batch' => $batch->id_batch,
            'jenis' => JenisWaste::TRIMMING->value,
            'qty' => '1.5',
        ]],
    ]);

    expect($waste->catatan)->toBe('Sisa trimming fillet');
    expect($waste->items)->toHaveCount(1);

    $wasteItem = $waste->items->first();
    expect($wasteItem->jenis)->toBe(JenisWaste::TRIMMING);
    expect(bccomp((string) $wasteItem->qty, '1.5', 3))->toBe(0);
    expect(bccomp((string) $wasteItem->nilai, '600000', 2))->toBe(0);
    expect(bccomp((string) $waste->totalNilai(), '600000', 2))->toBe(0);

    expect(bccomp(app(InventoryService::class)->saldoBatch($warehouse->id_warehouse, $batch->id_batch), '3.5', 3))->toBe(0);

    $movement = StockMovement::query()->firstOrFail();
    expect($movement->tipe_mutasi)->toBe(TipeMutasi::WASTE);
    expect($movement->ref_tipe)->toBe('WASTE');
    expect($movement->ref_id)->toBe($waste->id_waste);
    expect(bccomp((string) $movement->qty, '-1.5', 3))->toBe(0);
    expect(bccomp((string) $movement->nilai, '-600000', 2))->toBe(0);

    expect(AuditLog::query()->where('tabel', 'wastes')->where('aksi', 'CREATE')->count())->toBe(1);
    expect(AuditLog::query()->where('tabel', 'waste_items')->where('aksi', 'CREATE')->count())->toBe(1);
});

it('menolak waste bila stok batch tidak cukup tanpa mengubah stok', function () {
    $inventory = buatPengguna(Peran::INVENTORY);
    $this->actingAs($inventory);

    $item = Item::factory()->create(['nama' => 'Tuna Bluefin', 'satuan_beli' => 'kg']);
    $warehouse = Warehouse::factory()->create(['nama' => 'Chiller Seafood']);
    $batch = buatBatchStok($item, $warehouse, '1.000', '650000.00');

    expect(fn () => app(WasteService::class)->catat([
        'tgl' => now()->toDateString(),
        'id_warehouse' => $warehouse->id_warehouse,
        'catatan' => 'Rusak',
        'items' => [[
            'id_batch' => $batch->id_batch,
            'jenis' => JenisWaste::RUSAK->value,
            'qty' => '2',
        ]],
    ]))->toThrow(DomainException::class, 'tidak cukup');

    expect(Waste::query()->count())->toBe(0);
    expect(WasteItem::query()->count())->toBe(0);
    expect(bccomp(app(InventoryService::class)->saldoBatch($warehouse->id_warehouse, $batch->id_batch), '1', 3))->toBe(0);
    expect(StockMovement::query()->count())->toBe(0);
});

it('mewajibkan alasan waste dan menolak periode tutup', function () {
    $inventory = buatPengguna(Peran::INVENTORY);
    $this->actingAs($inventory);

    $item = Item::factory()->create();
    $warehouse = Warehouse::factory()->create();
    $batch = buatBatchStok($item, $warehouse, '2.000');

    expect(fn () => app(WasteService::class)->catat([
        'tgl' => now()->toDateString(),
        'id_warehouse' => $warehouse->id_warehouse,
        'catatan' => '   ',
        'items' => [['id_batch' => $batch->id_batch, 'jenis' => 'TRIMMING', 'qty' => '1']],
    ]))->toThrow(InvalidArgumentException::class, 'Alasan waste wajib diisi');

    DB::table('periods')->insert([
        'bulan' => now()->month,
        'tahun' => now()->year,
        'status' => 'TUTUP',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    expect(fn () => app(WasteService::class)->catat([
        'tgl' => now()->toDateString(),
        'id_warehouse' => $warehouse->id_warehouse,
        'catatan' => 'Rusak',
        'items' => [['id_batch' => $batch->id_batch, 'jenis' => 'RUSAK', 'qty' => '1']],
    ]))->toThrow(DomainException::class, 'sudah ditutup');
});

it('menolak perubahan dan penghapusan waste yang sudah tercatat', function () {
    $inventory = buatPengguna(Peran::INVENTORY);
    $this->actingAs($inventory);

    $item = Item::factory()->create();
    $warehouse = Warehouse::factory()->create();
    $batch = buatBatchStok($item, $warehouse, '2.000');

    $waste = app(WasteService::class)->catat([
        'tgl' => now()->toDateString(),
        'id_warehouse' => $warehouse->id_warehouse,
        'catatan' => 'Rusak',
        'items' => [['id_batch' => $batch->id_batch, 'jenis' => 'RUSAK', 'qty' => '1']],
    ]);

    expect(fn () => $waste->delete())->toThrow(LogicException::class, 'tidak dapat dihapus');
    expect(fn () => $waste->items->first()->delete())->toThrow(LogicException::class, 'tidak dapat dihapus');
    expect(fn () => $waste->items->first()->update(['qty' => '0.5']))->toThrow(LogicException::class, 'tidak dapat diubah');
});

it('membatalkan seluruh posting waste bila gagal di tengah', function () {
    $inventory = buatPengguna(Peran::INVENTORY);
    $this->actingAs($inventory);

    $item = Item::factory()->create();
    $warehouse = Warehouse::factory()->create();
    $batch = buatBatchStok($item, $warehouse, '5.000', '400000.00');

    DB::listen(function ($query) {
        if (str_contains($query->sql, 'insert into') && str_contains($query->sql, 'stock_movements')) {
            throw new RuntimeException('gagal di tengah posting waste');
        }
    });

    expect(fn () => app(WasteService::class)->catat([
        'tgl' => now()->toDateString(),
        'id_warehouse' => $warehouse->id_warehouse,
        'catatan' => 'Rusak',
        'items' => [['id_batch' => $batch->id_batch, 'jenis' => 'RUSAK', 'qty' => '1']],
    ]))->toThrow(RuntimeException::class, 'gagal di tengah posting waste');

    expect(Waste::query()->count())->toBe(0);
    expect(WasteItem::query()->count())->toBe(0);
    expect(StockMovement::query()->count())->toBe(0);
    expect(bccomp(app(InventoryService::class)->saldoBatch($warehouse->id_warehouse, $batch->id_batch), '5', 3))->toBe(0);
});
