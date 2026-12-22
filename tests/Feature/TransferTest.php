<?php

use App\Enums\Peran;
use App\Enums\StatusTransfer;
use App\Enums\TipeMutasi;
use App\Models\Item;
use App\Models\StockMovement;
use App\Models\Transfer;
use App\Models\Warehouse;
use App\Services\InventoryService;
use App\Services\TransferService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

it('membuat draf transfer dengan alokasi FEFO lalu mengurangi stok asal saat dikirim', function () {
    $inventory = buatPengguna(Peran::INVENTORY);
    $this->actingAs($inventory);

    $item = Item::factory()->create([
        'kode' => 'SJ-SLM-01',
        'nama' => 'Salmon Norwegia',
        'satuan_beli' => 'kg',
    ]);
    $asal = Warehouse::factory()->create(['nama' => 'Chiller Seafood']);
    $tujuan = Warehouse::factory()->create(['nama' => 'Kitchen']);

    $awal = buatBatchStok($item, $asal, '2.000', '400000.00', CarbonImmutable::now()->addDays(2)->toDateString(), 'SAL-25');
    $akhir = buatBatchStok($item, $asal, '2.000', '420000.00', CarbonImmutable::now()->addDays(4)->toDateString(), 'SAL-27');

    $service = app(TransferService::class);
    $transfer = $service->simpanDraft([
        'wh_asal' => $asal->id_warehouse,
        'wh_tujuan' => $tujuan->id_warehouse,
        'tgl' => now()->toDateString(),
        'items' => [['id_item' => $item->id_item, 'qty' => '3']],
    ]);

    expect($transfer->no_transfer)->toBe('TRF-0001');
    expect($transfer->status)->toBe(StatusTransfer::DRAFT);
    expect($transfer->items)->toHaveCount(2);

    $barisAwal = $transfer->items->firstWhere('id_batch', $awal->id_batch);
    $barisAkhir = $transfer->items->firstWhere('id_batch', $akhir->id_batch);
    expect(bccomp((string) $barisAwal->qty_kirim, '2', 3))->toBe(0);
    expect(bccomp((string) $barisAkhir->qty_kirim, '1', 3))->toBe(0);

    $inventoryService = app(InventoryService::class);
    expect(bccomp($inventoryService->saldoBatch($asal->id_warehouse, $awal->id_batch), '2', 3))->toBe(0);

    $dikirim = $service->kirim($transfer);

    expect($dikirim->status)->toBe(StatusTransfer::DIKIRIM);
    expect(bccomp($inventoryService->saldoBatch($asal->id_warehouse, $awal->id_batch), '0', 3))->toBe(0);
    expect(bccomp($inventoryService->saldoBatch($asal->id_warehouse, $akhir->id_batch), '1', 3))->toBe(0);
    expect(bccomp($inventoryService->saldoBatch($tujuan->id_warehouse, $awal->id_batch), '0', 3))->toBe(0);

    $mutasi = StockMovement::query()->where('tipe_mutasi', TipeMutasi::TRF_OUT->value)->orderBy('id_mutasi')->get();
    expect($mutasi)->toHaveCount(2);
    expect($mutasi[0]->ref_tipe)->toBe('TRF');
    expect($mutasi[0]->ref_id)->toBe($transfer->id_transfer);
    expect(bccomp((string) $mutasi[0]->qty, '-2', 3))->toBe(0);
    expect(bccomp((string) $mutasi[0]->nilai, '-800000', 2))->toBe(0);
    expect(bccomp((string) $mutasi[1]->qty, '-1', 3))->toBe(0);
    expect(bccomp((string) $mutasi[1]->nilai, '-420000', 2))->toBe(0);
});

it('menambah stok tujuan saat konfirmasi dan mewajibkan alasan bila qty terima kurang', function () {
    $inventory = buatPengguna(Peran::INVENTORY);
    $this->actingAs($inventory);

    $item = Item::factory()->create(['nama' => 'Tuna Bluefin', 'satuan_beli' => 'kg']);
    $asal = Warehouse::factory()->create();
    $tujuan = Warehouse::factory()->create();
    $batch = buatBatchStok($item, $asal, '5.000', '650000.00');

    $service = app(TransferService::class);
    $transfer = $service->simpanDraft([
        'wh_asal' => $asal->id_warehouse,
        'wh_tujuan' => $tujuan->id_warehouse,
        'tgl' => now()->toDateString(),
        'items' => [['id_item' => $item->id_item, 'qty' => '3']],
    ]);
    $dikirim = $service->kirim($transfer);
    $baris = $dikirim->items->first();

    expect(fn () => $service->konfirmasi($dikirim, [$baris->id_trf_item => '2.5']))
        ->toThrow(InvalidArgumentException::class, 'Alasan selisih wajib diisi');

    expect($dikirim->fresh()->status)->toBe(StatusTransfer::DIKIRIM);
    expect(bccomp(app(InventoryService::class)->saldoBatch($tujuan->id_warehouse, $batch->id_batch), '0', 3))->toBe(0);

    $selesai = $service->konfirmasi(
        $dikirim,
        [$baris->id_trf_item => '2.5'],
        [$baris->id_trf_item => 'Sebagian tumpah saat perjalanan'],
    );

    expect($selesai->status)->toBe(StatusTransfer::SELESAI);
    $barisSelesai = $selesai->items->first();
    expect(bccomp((string) $barisSelesai->qty_terima, '2.5', 3))->toBe(0);
    expect($barisSelesai->alasan_selisih)->toBe('Sebagian tumpah saat perjalanan');

    expect(bccomp(app(InventoryService::class)->saldoBatch($asal->id_warehouse, $batch->id_batch), '2', 3))->toBe(0);
    expect(bccomp(app(InventoryService::class)->saldoBatch($tujuan->id_warehouse, $batch->id_batch), '2.5', 3))->toBe(0);

    $masuk = StockMovement::query()->where('tipe_mutasi', TipeMutasi::TRF_IN->value)->firstOrFail();
    expect(bccomp((string) $masuk->qty, '2.5', 3))->toBe(0);
    expect(bccomp((string) $masuk->nilai, '1625000', 2))->toBe(0);
    expect($masuk->ref_tipe)->toBe('TRF');
});

it('menolak transfer yang melebihi stok asal dan menampilkan stok tersedia', function () {
    $inventory = buatPengguna(Peran::INVENTORY);
    $this->actingAs($inventory);

    $item = Item::factory()->create(['nama' => 'Hamachi', 'satuan_beli' => 'kg']);
    $asal = Warehouse::factory()->create(['nama' => 'Chiller Seafood']);
    $tujuan = Warehouse::factory()->create(['nama' => 'Kitchen']);
    buatBatchStok($item, $asal, '1.000', '520000.00');

    expect(fn () => app(TransferService::class)->simpanDraft([
        'wh_asal' => $asal->id_warehouse,
        'wh_tujuan' => $tujuan->id_warehouse,
        'tgl' => now()->toDateString(),
        'items' => [['id_item' => $item->id_item, 'qty' => '2']],
    ]))->toThrow(DomainException::class, 'Stok Hamachi di Chiller Seafood tidak cukup. Tersedia 1 kg.');

    expect(Transfer::query()->count())->toBe(0);
});

it('menolak konfirmasi qty terima yang melebihi qty kirim', function () {
    $inventory = buatPengguna(Peran::INVENTORY);
    $this->actingAs($inventory);

    $item = Item::factory()->create();
    $asal = Warehouse::factory()->create();
    $tujuan = Warehouse::factory()->create();
    $batch = buatBatchStok($item, $asal, '3.000');

    $service = app(TransferService::class);
    $transfer = $service->simpanDraft([
        'wh_asal' => $asal->id_warehouse,
        'wh_tujuan' => $tujuan->id_warehouse,
        'tgl' => now()->toDateString(),
        'items' => [['id_item' => $item->id_item, 'qty' => '2']],
    ]);
    $dikirim = $service->kirim($transfer);
    $baris = $dikirim->items->first();

    expect(fn () => $service->konfirmasi($dikirim, [$baris->id_trf_item => '2.5']))
        ->toThrow(DomainException::class, 'melebihi qty kirim');

    expect($dikirim->fresh()->status)->toBe(StatusTransfer::DIKIRIM);
    expect(bccomp(app(InventoryService::class)->saldoBatch($tujuan->id_warehouse, $batch->id_batch), '0', 3))->toBe(0);
});

it('membatalkan transfer draf dan menolak hapus dokumen transfer', function () {
    $inventory = buatPengguna(Peran::INVENTORY);
    $this->actingAs($inventory);

    $item = Item::factory()->create();
    $asal = Warehouse::factory()->create();
    $tujuan = Warehouse::factory()->create();
    buatBatchStok($item, $asal, '2.000');

    $service = app(TransferService::class);
    $transfer = $service->simpanDraft([
        'wh_asal' => $asal->id_warehouse,
        'wh_tujuan' => $tujuan->id_warehouse,
        'tgl' => now()->toDateString(),
        'items' => [['id_item' => $item->id_item, 'qty' => '1']],
    ]);

    $batal = $service->batalkan($transfer);
    expect($batal->status)->toBe(StatusTransfer::BATAL);

    expect(fn () => $service->kirim($transfer->fresh()))
        ->toThrow(DomainException::class, 'Hanya transfer berstatus DRAFT');
    expect(fn () => $transfer->fresh()->delete())
        ->toThrow(LogicException::class, 'tidak dapat dihapus');
});

it('menolak transfer pada periode tutup', function () {
    $inventory = buatPengguna(Peran::INVENTORY);
    $this->actingAs($inventory);

    $item = Item::factory()->create();
    $asal = Warehouse::factory()->create();
    $tujuan = Warehouse::factory()->create();
    buatBatchStok($item, $asal, '2.000');

    DB::table('periods')->insert([
        'bulan' => now()->month,
        'tahun' => now()->year,
        'status' => 'TUTUP',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    expect(fn () => app(TransferService::class)->simpanDraft([
        'wh_asal' => $asal->id_warehouse,
        'wh_tujuan' => $tujuan->id_warehouse,
        'tgl' => now()->toDateString(),
        'items' => [['id_item' => $item->id_item, 'qty' => '1']],
    ]))->toThrow(DomainException::class, 'sudah ditutup');
});

it('membatalkan seluruh posting kirim transfer bila gagal di tengah', function () {
    $inventory = buatPengguna(Peran::INVENTORY);
    $this->actingAs($inventory);

    $item = Item::factory()->create();
    $asal = Warehouse::factory()->create();
    $tujuan = Warehouse::factory()->create();
    $batch1 = buatBatchStok($item, $asal, '2.000', '400000.00', CarbonImmutable::now()->addDays(2)->toDateString());
    $batch2 = buatBatchStok($item, $asal, '2.000', '400000.00', CarbonImmutable::now()->addDays(4)->toDateString());

    $service = app(TransferService::class);
    $transfer = $service->simpanDraft([
        'wh_asal' => $asal->id_warehouse,
        'wh_tujuan' => $tujuan->id_warehouse,
        'tgl' => now()->toDateString(),
        'items' => [['id_item' => $item->id_item, 'qty' => '3']],
    ]);

    $jumlahInsert = 0;
    DB::listen(function ($query) use (&$jumlahInsert) {
        if (str_contains($query->sql, 'insert into') && str_contains($query->sql, 'stock_movements')) {
            $jumlahInsert++;
            if ($jumlahInsert === 2) {
                throw new RuntimeException('gagal di tengah kirim transfer');
            }
        }
    });

    expect(fn () => $service->kirim($transfer))
        ->toThrow(RuntimeException::class, 'gagal di tengah kirim transfer');

    $inventoryService = app(InventoryService::class);
    expect($transfer->fresh()->status)->toBe(StatusTransfer::DRAFT);
    expect(bccomp($inventoryService->saldoBatch($asal->id_warehouse, $batch1->id_batch), '2', 3))->toBe(0);
    expect(bccomp($inventoryService->saldoBatch($asal->id_warehouse, $batch2->id_batch), '2', 3))->toBe(0);
    expect(StockMovement::query()->where('tipe_mutasi', TipeMutasi::TRF_OUT->value)->count())->toBe(0);
});
