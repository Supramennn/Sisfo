<?php

use App\Enums\Peran;
use App\Livewire\Admin\AuditLogList;
use App\Models\AuditLog;
use App\Models\Item;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

it('tidak menyimpan field sensitif pada audit log pengguna', function () {
    $this->seed(RoleSeeder::class);
    $manajer = buatPengguna(Peran::MANAJER_AKUNTANSI);
    $this->actingAs($manajer);

    $user = User::factory()->peran(Peran::SALES)->create();

    $log = AuditLog::query()->where('tabel', 'users')->where('id_record', $user->id_user)->first();

    expect($log)->not->toBeNull();
    expect($log->nilai_baru)->not->toHaveKey('password_hash');
    expect($log->nilai_baru)->not->toHaveKey('remember_token');
    expect(json_encode($log->nilai_baru))->not->toContain('Rahasia#12345');
});

it('menolak perubahan dan penghapusan audit log', function () {
    $this->actingAs(buatPengguna(Peran::INVENTORY));
    Item::factory()->create();
    $log = AuditLog::query()->firstOrFail();
    $jumlah = AuditLog::query()->count();

    expect(fn () => $log->update(['aksi' => 'DELETE']))->toThrow(LogicException::class);
    expect(fn () => $log->delete())->toThrow(LogicException::class);

    expect(AuditLog::query()->count())->toBe($jumlah);
});

it('membatalkan audit log bila transaksi gagal di tengah jalan', function () {
    $inventory = buatPengguna(Peran::INVENTORY);
    $item = Item::factory()->create(['harga_beli_terakhir' => '380000.00']);
    $this->actingAs($inventory);
    $jumlahAwal = AuditLog::query()->count();

    try {
        DB::transaction(function () use ($item) {
            $item->update(['harga_beli_terakhir' => '500000.00']);

            throw new RuntimeException('gagal di tengah');
        });
    } catch (RuntimeException) {
        // Diharapkan.
    }

    expect(AuditLog::query()->count())->toBe($jumlahAwal);
    expect(bccomp((string) $item->fresh()->harga_beli_terakhir, '380000', 2))->toBe(0);
});

it('menampilkan dan memfilter audit log hanya untuk Manajer Accounting', function () {
    $this->seed(RoleSeeder::class);
    $manajer = buatPengguna(Peran::MANAJER_AKUNTANSI);
    $inventory = buatPengguna(Peran::INVENTORY);

    $this->actingAs($inventory);
    $item = Item::factory()->create(['kode' => 'SJ-SLM-01']);
    $item->update(['harga_beli_terakhir' => '410000.00']);

    $this->actingAs($inventory)->get('/admin/audit')->assertForbidden();

    Livewire::actingAs($manajer)
        ->test(AuditLogList::class)
        ->assertSee('items')
        ->set('tabel', 'items')
        ->set('aksi', 'UPDATE')
        ->assertSee('UPDATE')
        ->assertSee('410000')
        ->call('resetFilter')
        ->assertSet('tabel', '');
});

it('memvalidasi format tanggal filter audit log', function () {
    $manajer = buatPengguna(Peran::MANAJER_AKUNTANSI);

    Livewire::actingAs($manajer)
        ->test(AuditLogList::class)
        ->set('dari', 'bukan-tanggal')
        ->assertHasErrors('dari');
});
