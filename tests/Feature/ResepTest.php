<?php

use App\Enums\AksiAudit;
use App\Enums\JenisMenu;
use App\Enums\Peran;
use App\Enums\WarehouseTipe;
use App\Livewire\Penjualan\ResepManager;
use App\Models\AuditLog;
use App\Models\Item;
use App\Models\Menu;
use App\Models\Recipe;
use App\Models\Warehouse;
use App\Services\RecipeService;
use App\Support\Format;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

afterEach(function () {
    Carbon::setTestNow();
});

it('menghitung HPP standar nigiri salmon dari resep dan yield', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-22 10:00:00'));

    $salmon = Item::factory()->create([
        'kode' => 'SJ-SLM-01',
        'nama' => 'Salmon Norwegia',
        'satuan_beli' => 'kg',
        'satuan_pakai' => 'g',
        'konversi' => '1000.000',
        'harga_beli_terakhir' => '400000.00',
    ]);
    $chiller = Warehouse::factory()->create(['tipe' => WarehouseTipe::CHILLER]);
    buatBatchStok($salmon, $chiller, '2.000', '400000.00', '2026-12-25', 'SAL-01');

    $menu = Menu::factory()->create([
        'nama' => 'Nigiri Salmon',
        'jenis' => JenisMenu::ALA_CARTE,
        'harga_jual' => '45000.00',
    ]);
    Recipe::factory()->create([
        'id_menu' => $menu->id_menu,
        'id_item' => $salmon->id_item,
        'qty_bersih' => '25.000',
        'yield_persen' => '70.00',
    ]);

    $service = app(RecipeService::class);
    $harga = $service->hargaStandar($salmon);

    expect($harga['sumber'])->toBe('batch');
    expect(bccomp($harga['harga_beli'], '400000', 6))->toBe(0);
    expect(bccomp($harga['harga_pakai'], '400', 8))->toBe(0);

    $biaya = $service->biayaBahan($salmon, '25', '70');

    expect(bccomp($biaya['bahan_kotor'], '35.714285', 6))->toBe(0);
    expect($biaya['satuan_pakai'])->toBe('g');
    expect($biaya['biaya'])->toBe('14285.71');
    expect(Format::rupiah($biaya['biaya']))->toBe('Rp14.286');
    expect($service->hppStandar($menu))->toBe('14285.71');

    $rincian = $service->rincianMenu($menu);
    expect($rincian['baris'])->toHaveCount(1);
    expect($rincian['total_hpp'])->toBe('14285.71');
});

it('memakai rata-rata tertimbang batch aktif dan fallback ke harga beli terakhir', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-22 10:00:00'));

    $salmon = Item::factory()->create(['harga_beli_terakhir' => '380000.00']);
    $chiller = Warehouse::factory()->create(['tipe' => WarehouseTipe::CHILLER]);
    buatBatchStok($salmon, $chiller, '1.000', '300000.00', '2026-12-25', 'SAL-AKTIF-1');
    buatBatchStok($salmon, $chiller, '1.000', '500000.00', '2026-12-26', 'SAL-AKTIF-2');
    buatBatchStok($salmon, $chiller, '10.000', '999000.00', '2026-12-20', 'SAL-KEDALUWARSA');

    $tuna = Item::factory()->create(['harga_beli_terakhir' => '380000.00']);
    buatBatchStok($tuna, $chiller, '5.000', '999000.00', '2026-12-20', 'TUN-KEDALUWARSA');

    $service = app(RecipeService::class);

    $hargaSalmon = $service->hargaStandar($salmon);
    expect($hargaSalmon['sumber'])->toBe('batch');
    expect(bccomp($hargaSalmon['harga_beli'], '400000', 6))->toBe(0);
    expect(bccomp($hargaSalmon['harga_pakai'], '400', 8))->toBe(0);

    $hargaTuna = $service->hargaStandar($tuna);
    expect($hargaTuna['sumber'])->toBe('terakhir');
    expect(bccomp($hargaTuna['harga_beli'], '380000', 6))->toBe(0);
    expect(bccomp($hargaTuna['harga_pakai'], '380', 8))->toBe(0);
});

it('menyimpan menu dan resep serta mencatat audit perubahan', function () {
    $inventory = buatPengguna(Peran::INVENTORY);
    $this->actingAs($inventory);

    $salmon = Item::factory()->create(['nama' => 'Salmon Norwegia']);
    $service = app(RecipeService::class);

    $menu = $service->simpanMenu([
        'nama' => 'Nigiri Salmon',
        'jenis' => JenisMenu::ALA_CARTE->value,
        'harga_jual' => '45000',
        'aktif' => true,
    ]);

    expect($menu->nama)->toBe('Nigiri Salmon');
    expect($menu->jenis)->toBe(JenisMenu::ALA_CARTE);
    expect(bccomp((string) $menu->harga_jual, '45000', 2))->toBe(0);

    $menu = $service->simpanMenu([
        'nama' => 'Nigiri Salmon Premium',
        'jenis' => JenisMenu::ALA_CARTE->value,
        'harga_jual' => '55000.50',
        'aktif' => false,
    ], $menu);

    expect($menu->nama)->toBe('Nigiri Salmon Premium');
    expect($menu->aktif)->toBeFalse();
    expect(bccomp((string) $menu->harga_jual, '55000.50', 2))->toBe(0);

    $hasil = $service->simpanResep($menu, [
        ['id_item' => $salmon->id_item, 'qty_bersih' => '25', 'yield_persen' => '70'],
    ]);

    expect($hasil->recipes)->toHaveCount(1);
    expect(AuditLog::query()->where('tabel', 'menus')->where('aksi', AksiAudit::CREATE->value)->count())->toBe(1);
    expect(AuditLog::query()->where('tabel', 'menus')->where('aksi', AksiAudit::UPDATE->value)->count())->toBe(1);
    expect(AuditLog::query()->where('tabel', 'recipes')->where('aksi', AksiAudit::CREATE->value)->count())->toBe(1);

    $service->simpanResep($menu, [
        ['id_item' => $salmon->id_item, 'qty_bersih' => '30', 'yield_persen' => '80'],
    ]);

    expect($menu->recipes()->count())->toBe(1);
    expect(bccomp((string) $menu->recipes()->first()->qty_bersih, '30', 3))->toBe(0);
    expect(AuditLog::query()->where('tabel', 'recipes')->where('aksi', AksiAudit::DELETE->value)->count())->toBe(1);
    expect(AuditLog::query()->where('tabel', 'recipes')->where('aksi', AksiAudit::CREATE->value)->count())->toBe(2);
});

it('menolak data menu dan resep yang tidak valid', function () {
    $salmon = Item::factory()->create(['aktif' => true]);
    $nonaktif = Item::factory()->create(['aktif' => false]);
    $menu = Menu::factory()->create();
    $service = app(RecipeService::class);

    expect(fn () => $service->simpanMenu(['nama' => '', 'jenis' => 'ALA_CARTE', 'harga_jual' => '45000']))
        ->toThrow(InvalidArgumentException::class, 'Nama menu wajib diisi');
    expect(fn () => $service->simpanMenu(['nama' => 'Menu X', 'jenis' => 'SALAH', 'harga_jual' => '45000']))
        ->toThrow(InvalidArgumentException::class, 'Jenis menu tidak valid');
    expect(fn () => $service->simpanMenu(['nama' => 'Menu X', 'jenis' => 'ALA_CARTE', 'harga_jual' => '0']))
        ->toThrow(InvalidArgumentException::class, 'Harga jual harus lebih dari 0');

    expect(fn () => $service->simpanResep($menu, []))
        ->toThrow(InvalidArgumentException::class, 'Resep minimal berisi satu bahan');
    expect(fn () => $service->simpanResep($menu, [
        ['id_item' => $salmon->id_item, 'qty_bersih' => '0', 'yield_persen' => '100'],
    ]))->toThrow(InvalidArgumentException::class, 'Qty bersih harus lebih dari 0');
    expect(fn () => $service->simpanResep($menu, [
        ['id_item' => $salmon->id_item, 'qty_bersih' => '25', 'yield_persen' => '0'],
    ]))->toThrow(InvalidArgumentException::class, 'Yield harus lebih dari 0');
    expect(fn () => $service->simpanResep($menu, [
        ['id_item' => $salmon->id_item, 'qty_bersih' => '25', 'yield_persen' => '101'],
    ]))->toThrow(InvalidArgumentException::class, 'Yield harus lebih dari 0');
    expect(fn () => $service->simpanResep($menu, [
        ['id_item' => $salmon->id_item, 'qty_bersih' => 'abc', 'yield_persen' => '100'],
    ]))->toThrow(InvalidArgumentException::class);
    expect(fn () => $service->simpanResep($menu, [
        ['id_item' => $salmon->id_item, 'qty_bersih' => '25', 'yield_persen' => '100'],
        ['id_item' => $salmon->id_item, 'qty_bersih' => '10', 'yield_persen' => '100'],
    ]))->toThrow(InvalidArgumentException::class, 'tidak boleh muncul lebih dari sekali');
    expect(fn () => $service->simpanResep($menu, [
        ['id_item' => $nonaktif->id_item, 'qty_bersih' => '25', 'yield_persen' => '100'],
    ]))->toThrow(InvalidArgumentException::class, 'tidak aktif');

    expect(Recipe::query()->count())->toBe(0);
});

it('mengelola menu dan resep lewat layar Inventory dengan pratinjau HPP', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-22 10:00:00'));

    $inventory = buatPengguna(Peran::INVENTORY);
    $salmon = Item::factory()->create([
        'kode' => 'SJ-SLM-01',
        'nama' => 'Salmon Norwegia',
        'satuan_beli' => 'kg',
        'satuan_pakai' => 'g',
        'konversi' => '1000.000',
        'harga_beli_terakhir' => '400000.00',
        'aktif' => true,
    ]);
    $chiller = Warehouse::factory()->create(['tipe' => WarehouseTipe::CHILLER]);
    buatBatchStok($salmon, $chiller, '2.000', '400000.00', '2026-12-25', 'SAL-01');

    $layar = Livewire::actingAs($inventory)->test(ResepManager::class)
        ->assertSee('Resep dan BOM')
        ->call('bukaFormMenu')
        ->set('nama', 'Nigiri Salmon')
        ->set('jenis', JenisMenu::ALA_CARTE->value)
        ->set('harga_jual', '45000')
        ->call('simpanMenu')
        ->assertHasNoErrors()
        ->assertSee('Nigiri Salmon');

    $menu = Menu::query()->firstOrFail();

    $layar->call('bukaResep', $menu->id_menu)
        ->call('tambahBaris')
        ->set('lines.0.id_item', (string) $salmon->id_item)
        ->set('lines.0.qty_bersih', '25')
        ->set('lines.0.yield_persen', '70')
        ->assertSee('Rp14.286')
        ->assertSee('35,714 g')
        ->call('simpanResep')
        ->assertHasNoErrors();

    expect(Recipe::query()->where('id_menu', $menu->id_menu)->count())->toBe(1);

    $layar->call('bukaResep', $menu->id_menu)
        ->set('lines.0.yield_persen', '150')
        ->call('simpanResep')
        ->assertHasErrors('lines.0.yield_persen')
        ->assertSee('Yield harus lebih dari 0 dan maksimal 100%.');
});
