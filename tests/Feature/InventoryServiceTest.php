<?php

use App\Models\Item;
use App\Models\Warehouse;
use App\Services\InventoryService;
use App\Support\Kedaluwarsa;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

afterEach(function () {
    Carbon::setTestNow();
});

it('mengambil batch salmon kedaluwarsa 25 Nov lebih dulu saat mengeluarkan 3 kg', function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-24 10:00:00'));

    $item = Item::factory()->create([
        'kode' => 'SJ-SLM-01',
        'nama' => 'Salmon Norwegia',
        'satuan_beli' => 'kg',
        'satuan_pakai' => 'g',
        'konversi' => '1000.000',
    ]);
    $warehouse = Warehouse::factory()->create(['nama' => 'Chiller Seafood']);

    $awal = buatBatchStok($item, $warehouse, '2.000', '400000.00', '2026-11-25', 'SAL-25');
    $akhir = buatBatchStok($item, $warehouse, '2.000', '420000.00', '2026-11-27', 'SAL-27');

    $hasil = app(InventoryService::class)->alokasiFefo($warehouse->id_warehouse, $item->id_item, '3');

    expect($hasil)->toHaveCount(2);
    expect($hasil[0]['id_batch'])->toBe($awal->id_batch);
    expect(bccomp($hasil[0]['qty'], '2', 3))->toBe(0);
    expect($hasil[1]['id_batch'])->toBe($akhir->id_batch);
    expect(bccomp($hasil[1]['qty'], '1', 3))->toBe(0);
});

it('tidak mengalokasikan batch kedaluwarsa dan hanya memakai batch yang masih berlaku', function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-24 10:00:00'));

    $item = Item::factory()->create();
    $warehouse = Warehouse::factory()->create();

    $kedaluwarsa = buatBatchStok($item, $warehouse, '5.000', '400000.00', '2026-11-23', 'EXP-01');
    $berlaku = buatBatchStok($item, $warehouse, '2.000', '400000.00', '2026-11-27', 'OK-01');

    $service = app(InventoryService::class);

    $hasil = $service->alokasiFefo($warehouse->id_warehouse, $item->id_item, '1');
    expect($hasil)->toHaveCount(1);
    expect($hasil[0]['id_batch'])->toBe($berlaku->id_batch);
    expect($hasil[0]['id_batch'])->not->toBe($kedaluwarsa->id_batch);

    expect(fn () => $service->alokasiFefo($warehouse->id_warehouse, $item->id_item, '3'))
        ->toThrow(DomainException::class, 'tidak cukup');
});

it('menolak alokasi FEFO bila stok tidak cukup dan menyebut stok tersedia', function () {
    $item = Item::factory()->create(['nama' => 'Tuna Bluefin', 'satuan_beli' => 'kg']);
    $warehouse = Warehouse::factory()->create(['nama' => 'Chiller Seafood']);
    buatBatchStok($item, $warehouse, '1.500', '650000.00');

    expect(fn () => app(InventoryService::class)->alokasiFefo($warehouse->id_warehouse, $item->id_item, '2'))
        ->toThrow(DomainException::class, 'Stok Tuna Bluefin di Chiller Seafood tidak cukup. Tersedia 1,5 kg.');
});

it('menandai batch kedaluwarsa dan mendekati kedaluwarsa sesuai ambang 24 dan 48 jam', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-22 10:00:00'));

    $item = Item::factory()->create();
    $warehouse = Warehouse::factory()->create();

    buatBatchStok($item, $warehouse, '1.000', '400000.00', '2026-12-21', 'LEWAT');
    buatBatchStok($item, $warehouse, '2.000', '400000.00', '2026-12-22', 'HARI-INI');
    buatBatchStok($item, $warehouse, '3.000', '400000.00', '2026-12-23', 'BESOK');
    buatBatchStok($item, $warehouse, '4.000', '400000.00', '2026-12-27', 'AMAN');

    $peringatan = app(InventoryService::class)
        ->peringatanKedaluwarsa()
        ->keyBy('no_batch');

    expect($peringatan)->toHaveKeys(['LEWAT', 'HARI-INI', 'BESOK']);
    expect($peringatan)->not->toHaveKey('AMAN');
    expect($peringatan['LEWAT']['level'])->toBe(Kedaluwarsa::KEDALUWARSA);
    expect($peringatan['HARI-INI']['level'])->toBe(Kedaluwarsa::KRITIS);
    expect($peringatan['HARI-INI']['badge_class'])->toBe('badge-danger');
    expect($peringatan['BESOK']['level'])->toBe(Kedaluwarsa::PERINGATAN);
    expect($peringatan['BESOK']['badge_class'])->toBe('badge-warning');
});

it('mendeteksi stok di bawah minimum dalam satuan pakai', function () {
    $itemRendah = Item::factory()->create([
        'nama' => 'Salmon Rendah',
        'satuan_beli' => 'kg',
        'satuan_pakai' => 'g',
        'konversi' => '1000.000',
        'stok_min' => '2000.000',
    ]);
    $itemCukup = Item::factory()->create([
        'nama' => 'Salmon Cukup',
        'satuan_beli' => 'kg',
        'satuan_pakai' => 'g',
        'konversi' => '1000.000',
        'stok_min' => '2000.000',
    ]);
    $warehouse = Warehouse::factory()->create();

    buatBatchStok($itemRendah, $warehouse, '1.000');
    buatBatchStok($itemCukup, $warehouse, '2.000');

    $peringatan = app(InventoryService::class)
        ->peringatanStokMinimum()
        ->keyBy('nama');

    expect($peringatan)->toHaveKey('Salmon Rendah');
    expect($peringatan)->not->toHaveKey('Salmon Cukup');
    expect(bccomp($peringatan['Salmon Rendah']['stok_pakai'], '1000', 3))->toBe(0);
    expect(bccomp($peringatan['Salmon Rendah']['stok_min'], '2000', 3))->toBe(0);
});

it('menolak transaksi pada periode tutup', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-22 10:00:00'));

    DB::table('periods')->insert([
        'bulan' => 12,
        'tahun' => 2026,
        'status' => 'TUTUP',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    expect(fn () => app(InventoryService::class)->pastikanPeriodeBuka(
        CarbonImmutable::parse('2026-12-22'),
        'Opname'
    ))->toThrow(DomainException::class, 'sudah ditutup');
});
