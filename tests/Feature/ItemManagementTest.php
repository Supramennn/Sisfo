<?php

use App\Enums\ItemKategori;
use App\Enums\Peran;
use App\Livewire\Master\ItemManager;
use App\Models\AuditLog;
use App\Models\Item;
use Livewire\Livewire;

function dataItem(array $ganti = []): array
{
    return array_merge([
        'kode' => 'SJ-SLM-01',
        'nama' => 'Salmon Norwegia',
        'kategori' => ItemKategori::SEAFOOD->value,
        'satuan_beli' => 'kg',
        'satuan_pakai' => 'g',
        'konversi' => '1000',
        'shelf_life_hari' => '3',
        'stok_min' => '2000',
        'harga_beli_terakhir' => '400000',
        'aktif' => true,
    ], $ganti);
}

it('memungkinkan Inventory menambah item', function () {
    $inventory = buatPengguna(Peran::INVENTORY);

    Livewire::actingAs($inventory)
        ->test(ItemManager::class)
        ->call('bukaForm')
        ->set(dataItem())
        ->call('simpan')
        ->assertHasNoErrors();

    $this->assertDatabaseHas('items', [
        'kode' => 'SJ-SLM-01',
        'nama' => 'Salmon Norwegia',
        'kategori' => 'SEAFOOD',
    ]);
    expect(AuditLog::query()->where('tabel', 'items')->where('aksi', 'CREATE')->count())->toBe(1);
});

it('menolak konversi nol atau negatif dan field wajib kosong', function () {
    $inventory = buatPengguna(Peran::INVENTORY);

    Livewire::actingAs($inventory)
        ->test(ItemManager::class)
        ->call('bukaForm')
        ->set(dataItem(['konversi' => '0']))
        ->call('simpan')
        ->assertHasErrors('konversi');

    Livewire::actingAs($inventory)
        ->test(ItemManager::class)
        ->call('bukaForm')
        ->set(dataItem(['nama' => '', 'kode' => '', 'satuan_beli' => '']))
        ->call('simpan')
        ->assertHasErrors(['nama', 'kode', 'satuan_beli']);

    Livewire::actingAs($inventory)
        ->test(ItemManager::class)
        ->call('bukaForm')
        ->set(dataItem(['konversi' => '-5', 'harga_beli_terakhir' => '12,5']))
        ->call('simpan')
        ->assertHasErrors(['konversi', 'harga_beli_terakhir']);

    expect(Item::query()->count())->toBe(0);
});

it('menolak kode item duplikat', function () {
    Item::factory()->create(['kode' => 'SJ-SLM-01']);
    $inventory = buatPengguna(Peran::INVENTORY);

    Livewire::actingAs($inventory)
        ->test(ItemManager::class)
        ->call('bukaForm')
        ->set(dataItem())
        ->call('simpan')
        ->assertHasErrors('kode');
});

it('menampilkan navigasi halaman pada daftar item', function () {
    Item::factory()->count(30)->create();
    $inventory = buatPengguna(Peran::INVENTORY);

    Livewire::actingAs($inventory)
        ->test(ItemManager::class)
        ->assertSee('Menampilkan 1 sampai 25 dari 30 data')
        ->assertSee('Berikutnya')
        ->call('setPage', 2)
        ->assertSee('Menampilkan 26 sampai 30 dari 30 data')
        ->assertSee('Sebelumnya');
});

it('tidak mengizinkan Purchasing menambah item', function () {
    $purchasing = buatPengguna(Peran::PURCHASING);

    Livewire::actingAs($purchasing)
        ->test(ItemManager::class)
        ->call('bukaForm')
        ->assertForbidden();
});

it('mencatat perubahan harga beli item di audit log dengan nilai lama dan baru', function () {
    $inventory = buatPengguna(Peran::INVENTORY);
    $item = Item::factory()->create(['harga_beli_terakhir' => '380000.00']);

    $this->actingAs($inventory);

    Livewire::test(ItemManager::class)
        ->call('edit', $item->id_item)
        ->set('harga_beli_terakhir', '400000')
        ->call('simpan')
        ->assertHasNoErrors();

    expect(bccomp((string) $item->fresh()->harga_beli_terakhir, '400000', 2))->toBe(0);

    $log = AuditLog::query()
        ->where('tabel', 'items')
        ->where('id_record', $item->id_item)
        ->where('aksi', 'UPDATE')
        ->latest('id_log')
        ->first();

    expect($log)->not->toBeNull();
    expect($log->id_user)->toBe($inventory->id_user);
    expect($log->waktu)->not->toBeNull();
    expect(bccomp((string) $log->nilai_lama['harga_beli_terakhir'], '380000', 2))->toBe(0);
    expect(bccomp((string) $log->nilai_baru['harga_beli_terakhir'], '400000', 2))->toBe(0);
});

it('menghapus item secara lunak dan mencatatnya', function () {
    $inventory = buatPengguna(Peran::INVENTORY);
    $item = Item::factory()->create();

    Livewire::actingAs($inventory)
        ->test(ItemManager::class)
        ->call('hapus', $item->id_item);

    $this->assertSoftDeleted('items', ['id_item' => $item->id_item]);
    expect(AuditLog::query()->where('tabel', 'items')->where('aksi', 'DELETE')->count())->toBe(1);
});
