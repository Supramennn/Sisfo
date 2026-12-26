<?php

use App\Enums\ItemKategori;
use App\Enums\JenisMenu;
use App\Enums\MetodeBayar;
use App\Enums\Peran;
use App\Enums\StatusOpname;
use App\Enums\StatusPenerimaan;
use App\Enums\StatusSale;
use App\Enums\WarehouseTipe;
use App\Livewire\Notifikasi\NotifikasiBell;
use App\Models\Item;
use App\Models\Menu;
use App\Models\PurchaseOrder;
use App\Models\Recipe;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use App\Notifications\NotifikasiSistem;
use App\Services\LaporanEksporService;
use App\Services\OpnameService;
use App\Services\PurchasingService;
use App\Services\ReceivingService;
use App\Services\SalesService;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

afterEach(function () {
    Carbon::setTestNow();
});

function notifPoSiapTerima(User $purchasing): array
{
    $supplier = Supplier::factory()->create();
    $item = Item::factory()->create([
        'kode' => 'SJ-NOTIF-01',
        'nama' => 'Salmon Notifikasi',
        'satuan_beli' => 'kg',
        'harga_beli_terakhir' => '380000.00',
    ]);

    $service = app(PurchasingService::class);
    $po = $service->simpanDraft([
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

    return [$service->kirim($po), $item];
}

function notifPayloadTerima(PurchaseOrder $po, Warehouse $warehouse, Item $item, array $line = []): array
{
    return [
        'id_po' => $po->id_po,
        'id_warehouse' => $warehouse->id_warehouse,
        'tgl_terima' => '2026-12-22',
        'no_faktur_supplier' => 'INV-NOTIF',
        'suhu_terima' => '3.5',
        'items' => [array_merge([
            'id_item' => $item->id_item,
            'qty_diterima' => '6',
            'qty_ditolak' => '0',
            'no_batch' => 'NOTIF-001',
            'tgl_kedaluwarsa' => '2026-12-25',
            'alasan_tolak' => '',
        ], $line)],
    ];
}

it('mengirim notifikasi persetujuan penerimaan hanya ke Manajer Accounting aktif saat melebihi sisa PO', function () {
    $purchasing = buatPengguna(Peran::PURCHASING);
    $inventory = buatPengguna(Peran::INVENTORY);
    $manajer = buatPengguna(Peran::MANAJER_AKUNTANSI);
    $manajerNonaktif = buatPengguna(Peran::MANAJER_AKUNTANSI, ['aktif' => false]);
    $finance = buatPengguna(Peran::FINANCE);
    $sales = buatPengguna(Peran::SALES);
    [$po, $item] = notifPoSiapTerima($purchasing);
    $warehouse = Warehouse::factory()->create();
    $this->actingAs($inventory);

    $receipt = app(ReceivingService::class)->simpanPenerimaan(
        notifPayloadTerima($po, $warehouse, $item)
    );

    expect($receipt->status)->toBe(StatusPenerimaan::MENUNGGU_APPROVAL);
    expect($manajer->notifications()->count())->toBe(1);
    expect($manajerNonaktif->notifications()->count())->toBe(0);
    expect($inventory->notifications()->count())->toBe(0);
    expect($finance->notifications()->count())->toBe(0);
    expect($sales->notifications()->count())->toBe(0);

    $notif = $manajer->notifications()->firstOrFail();
    expect($notif->type)->toBe(NotifikasiSistem::class);
    expect($notif->data['kategori'])->toBe('persetujuan_penerimaan');
    expect($notif->data['judul'])->toBe('Penerimaan menunggu persetujuan');
    expect($notif->data['pesan'])->toContain($receipt->no_gr);
    expect($notif->data['url'])->toBe('/pembelian/penerimaan');

    $normal = app(ReceivingService::class)->simpanPenerimaan(
        notifPayloadTerima($po, $warehouse, $item, [
            'qty_diterima' => '2',
            'no_batch' => 'NOTIF-001-NORMAL',
        ])
    );

    expect($normal->status)->toBe(StatusPenerimaan::SELESAI);
    expect($manajer->notifications()->count())->toBe(1);
});

it('mengirim notifikasi opname menunggu persetujuan ke Manajer Accounting tanpa meredam pengajuan ulang', function () {
    $inventory = buatPengguna(Peran::INVENTORY);
    $manajer = buatPengguna(Peran::MANAJER_AKUNTANSI);
    $this->actingAs($inventory);

    $item = Item::factory()->create(['nama' => 'Tuna Notifikasi', 'satuan_beli' => 'kg']);
    $warehouse = Warehouse::factory()->create();
    buatBatchStok($item, $warehouse, '100.000', '650000.00');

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
    expect($manajer->notifications()->count())->toBe(1);
    expect($inventory->notifications()->count())->toBe(0);

    $notif = $manajer->notifications()->firstOrFail();
    expect($notif->data['kategori'])->toBe('persetujuan_opname');
    expect($notif->data['judul'])->toBe('Opname menunggu persetujuan');
    expect($notif->data['url'])->toBe('/stok/opname-posting');
    expect($notif->data['pesan'])->toContain($menunggu->no_opname);

    $ditolak = $service->tolak($menunggu->fresh(), $manajer);
    expect($ditolak->status)->toBe(StatusOpname::DRAFT);
    $service->ajukan($ditolak->fresh());

    expect($manajer->notifications()->count())->toBe(2);
});

it('mengirim notifikasi penjualan menunggu stok ke Inventory dan tidak untuk penjualan yang langsung selesai', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-22 10:00:00'));

    $sales = buatPengguna(Peran::SALES);
    $inventory = buatPengguna(Peran::INVENTORY);
    $manajer = buatPengguna(Peran::MANAJER_AKUNTANSI);
    $kitchen = Warehouse::factory()->create(['nama' => 'Kitchen', 'tipe' => WarehouseTipe::KITCHEN]);
    $salmon = Item::factory()->create([
        'kode' => 'SJ-SLM-NOTIF',
        'nama' => 'Salmon Norwegia',
        'kategori' => ItemKategori::SEAFOOD,
        'satuan_beli' => 'kg',
        'satuan_pakai' => 'g',
        'konversi' => '1000.000',
        'harga_beli_terakhir' => '400000.00',
    ]);
    buatBatchStok($salmon, $kitchen, '0.040', '400000.00', '2026-12-25', 'SAL-NOTIF');
    $menu = Menu::factory()->create([
        'nama' => 'Nigiri Salmon Notifikasi',
        'jenis' => JenisMenu::ALA_CARTE,
        'harga_jual' => '45000.00',
        'aktif' => true,
    ]);
    Recipe::factory()->create([
        'id_menu' => $menu->id_menu,
        'id_item' => $salmon->id_item,
        'qty_bersih' => '100.000',
        'yield_persen' => '100.00',
    ]);

    $this->actingAs($sales);
    $service = app(SalesService::class);
    $sale = $service->catat([
        'tgl' => '2026-12-22',
        'id_user' => $sales->id_user,
        'metode_bayar' => MetodeBayar::TUNAI->value,
        'items' => [['id_menu' => $menu->id_menu, 'qty' => '1']],
    ]);

    expect($sale->status)->toBe(StatusSale::MENUNGGU_STOK);
    expect($inventory->notifications()->count())->toBe(1);
    expect($sales->notifications()->count())->toBe(0);
    expect($manajer->notifications()->count())->toBe(0);

    $notif = $inventory->notifications()->firstOrFail();
    expect($notif->data['kategori'])->toBe('persetujuan_penjualan');
    expect($notif->data['judul'])->toBe('Penjualan menunggu persetujuan stok');
    expect($notif->data['pesan'])->toContain($sale->no_sale);
    expect($notif->data['url'])->toBe('/penjualan');

    buatBatchStok($salmon, $kitchen, '0.500', '400000.00', '2026-12-26', 'SAL-NOTIF-CUKUP');
    $selesai = $service->catat([
        'tgl' => '2026-12-22',
        'id_user' => $sales->id_user,
        'metode_bayar' => MetodeBayar::KARTU->value,
        'items' => [['id_menu' => $menu->id_menu, 'qty' => '1']],
    ]);

    expect($selesai->status)->toBe(StatusSale::SELESAI);
    expect($inventory->notifications()->count())->toBe(1);
});

it('membuat notifikasi laporan siap dan gagal tanpa menghapus notifikasi cache ekspor', function () {
    Queue::fake();
    $finance = buatPengguna(Peran::FINANCE);
    $layanan = app(LaporanEksporService::class);

    $tokenSiap = $layanan->ajukan($finance->id_user, 'laba_rugi', 'xlsx', ['id_periode' => 0]);
    expect($finance->notifications()->count())->toBe(0);

    $layanan->tandaiSiap($finance->id_user, $tokenSiap, 'laporan/1/'.$tokenSiap.'.xlsx', 'laba-rugi.xlsx');
    $layanan->tandaiSiap($finance->id_user, $tokenSiap, 'laporan/1/'.$tokenSiap.'.xlsx', 'laba-rugi.xlsx');

    $notifSiap = $finance->notifications()->firstOrFail();
    expect($finance->notifications()->count())->toBe(1);
    expect($notifSiap->data['kategori'])->toBe('laporan_siap');
    expect($notifSiap->data['judul'])->toBe('Laporan siap diunduh');
    expect($notifSiap->data['pesan'])->toBe('Laba Rugi (Excel) siap diunduh.');
    expect($notifSiap->data['url'])->toBe('/laporan');

    $cache = collect($layanan->notifikasi($finance->id_user))->firstWhere('token', $tokenSiap);
    expect($cache['status'])->toBe('siap');
    expect($cache['nama_berkas'])->toBe('laba-rugi.xlsx');

    $tokenGagal = $layanan->ajukan($finance->id_user, 'neraca', 'pdf', ['id_periode' => 0]);
    $layanan->tandaiGagal($finance->id_user, $tokenGagal, 'Laporan gagal dibuat. Silakan coba lagi.');

    $notifGagal = $finance->notifications()
        ->get()
        ->first(fn ($notif) => ($notif->data['kategori'] ?? null) === 'laporan_gagal');
    expect($notifGagal)->not->toBeNull();
    expect($notifGagal->data['judul'])->toBe('Laporan gagal dibuat');
    expect($notifGagal->data['url'])->toBe('/laporan');

    $cacheGagal = collect($layanan->notifikasi($finance->id_user))->firstWhere('token', $tokenGagal);
    expect($cacheGagal['status'])->toBe('gagal');
});

it('mengirim peringatan kedaluwarsa dan stok minimum ke Inventory serta Purchasing sekali per hari', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-26 10:00:00'));

    $inventory = buatPengguna(Peran::INVENTORY);
    $purchasing = buatPengguna(Peran::PURCHASING);
    $manajer = buatPengguna(Peran::MANAJER_AKUNTANSI);
    $sales = buatPengguna(Peran::SALES);
    $warehouse = Warehouse::factory()->create(['nama' => 'Chiller Peringatan']);
    $item = Item::factory()->create([
        'kode' => 'SJ-EXP-01',
        'nama' => 'Salmon Peringatan',
        'satuan_beli' => 'kg',
        'satuan_pakai' => 'g',
        'konversi' => '1000.000',
        'stok_min' => '5000.000',
        'aktif' => true,
    ]);
    buatBatchStok($item, $warehouse, '1.000', '400000.00', '2026-12-25', 'EXP-01', '2026-12-20');

    $this->artisan('senju:notifikasi-peringatan')->assertSuccessful();

    foreach ([$inventory, $purchasing] as $penerima) {
        expect($penerima->notifications()->count())->toBe(2);
        $kategori = $penerima->notifications()->get()->pluck('data.kategori')->sort()->values()->all();
        expect($kategori)->toBe(['peringatan_kedaluwarsa', 'peringatan_stok_minimum']);
        $notif = $penerima->notifications()->get()->firstWhere('data.kategori', 'peringatan_kedaluwarsa');
        expect($notif->data['judul'])->toBe('Batch kedaluwarsa');
        expect($notif->data['url'])->toBe('/stok');
    }
    expect($manajer->notifications()->count())->toBe(0);
    expect($sales->notifications()->count())->toBe(0);

    $this->artisan('senju:notifikasi-peringatan')->assertSuccessful();
    expect($inventory->notifications()->count())->toBe(2);
    expect($purchasing->notifications()->count())->toBe(2);

    $this->travelTo(CarbonImmutable::parse('2026-12-27 10:00:00'));
    $this->artisan('senju:notifikasi-peringatan')->assertSuccessful();
    expect($inventory->notifications()->count())->toBe(4);
    expect($purchasing->notifications()->count())->toBe(4);
});

it('menampilkan lonceng notifikasi dan hanya mengizinkan pengguna membaca notifikasinya sendiri', function () {
    $inventory = buatPengguna(Peran::INVENTORY);
    $sales = buatPengguna(Peran::SALES);

    $inventory->notify(new NotifikasiSistem('uji-a-1', 'uji', 'Notifikasi Inventaris', 'Pesan untuk inventory.', '/stok'));
    $inventory->notify(new NotifikasiSistem('uji-a-2', 'uji', 'Notifikasi Kedua', 'Pesan kedua untuk inventory.'));
    $sales->notify(new NotifikasiSistem('uji-b-1', 'uji', 'Notifikasi Rahasia', 'Pesan untuk sales.'));

    $notifInventory = $inventory->notifications()->get();
    $denganUrl = $notifInventory->firstWhere('data.judul', 'Notifikasi Inventaris');
    $tanpaUrl = $notifInventory->firstWhere('data.judul', 'Notifikasi Kedua');
    $notifSales = $sales->notifications()->firstOrFail();

    $this->actingAs($inventory)->get('/dashboard')
        ->assertOk()
        ->assertSee('Notifikasi')
        ->assertSee('Notifikasi Inventaris')
        ->assertDontSee('Notifikasi Rahasia');

    $this->actingAs($sales)->get('/dashboard')
        ->assertOk()
        ->assertSee('Notifikasi Rahasia')
        ->assertDontSee('Notifikasi Inventaris');

    Livewire::actingAs($inventory)
        ->test(NotifikasiBell::class)
        ->assertSee('Notifikasi Inventaris')
        ->assertDontSee('Notifikasi Rahasia')
        ->assertViewHas('jumlahBelumDibaca', 2)
        ->call('buka', $denganUrl->id)
        ->assertRedirect('/stok');

    expect($denganUrl->fresh()->read_at)->not->toBeNull();
    expect($tanpaUrl->fresh()->read_at)->toBeNull();

    Livewire::actingAs($inventory)
        ->test(NotifikasiBell::class)
        ->call('tandaiDibaca', $tanpaUrl->id);

    expect($tanpaUrl->fresh()->read_at)->not->toBeNull();

    Livewire::actingAs($inventory)
        ->test(NotifikasiBell::class)
        ->call('buka', $notifSales->id)
        ->call('tandaiDibaca', $notifSales->id);

    expect($notifSales->fresh()->read_at)->toBeNull();

    $inventory->notify(new NotifikasiSistem('uji-a-3', 'uji', 'Notifikasi Ketiga', 'Pesan ketiga untuk inventory.'));
    Livewire::actingAs($inventory)
        ->test(NotifikasiBell::class)
        ->assertViewHas('jumlahBelumDibaca', 1)
        ->call('tandaiSemuaDibaca');

    expect($inventory->unreadNotifications()->count())->toBe(0);
    expect($sales->unreadNotifications()->count())->toBe(1);
});
