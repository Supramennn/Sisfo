<?php

use App\Enums\Peran;
use App\Livewire\Admin\UserManager;
use App\Models\AuditLog;
use App\Models\User;
use Database\Factories\UserFactory;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;

it('memungkinkan Manajer Accounting menambah pengguna dengan kata sandi ter-hash', function () {
    $this->seed(RoleSeeder::class);
    $manajer = buatPengguna(Peran::MANAJER_AKUNTANSI);

    Livewire::actingAs($manajer)
        ->test(UserManager::class)
        ->call('bukaForm')
        ->set('nama', 'Andi Pratama')
        ->set('username', 'andi')
        ->set('id_role', (string) idPeran(Peran::SALES))
        ->set('password', 'Rahasia#12345')
        ->set('password_confirmation', 'Rahasia#12345')
        ->set('aktif', true)
        ->call('simpan')
        ->assertHasNoErrors();

    $user = User::query()->where('username', 'andi')->firstOrFail();
    expect($user->nama)->toBe('Andi Pratama');
    expect($user->role->nama_role)->toBe(Peran::SALES->value);
    expect($user->password_hash)->not->toBe('Rahasia#12345');
    expect(Hash::check('Rahasia#12345', $user->password_hash))->toBeTrue();

    $log = AuditLog::query()->where('tabel', 'users')->where('id_record', $user->id_user)->first();
    expect($log->nilai_baru)->not->toHaveKey('password_hash');
});

it('menolak kata sandi lemah dan username duplikat', function () {
    $this->seed(RoleSeeder::class);
    $manajer = buatPengguna(Peran::MANAJER_AKUNTANSI);
    User::factory()->peran(Peran::SALES)->create(['username' => 'andi']);

    Livewire::actingAs($manajer)
        ->test(UserManager::class)
        ->call('bukaForm')
        ->set('nama', 'Andi Baru')
        ->set('username', 'andi')
        ->set('id_role', (string) idPeran(Peran::SALES))
        ->set('password', 'lemah')
        ->set('password_confirmation', 'lemah')
        ->call('simpan')
        ->assertHasErrors(['username', 'password']);
});

it('mencegah Manajer Accounting menonaktifkan akun sendiri', function () {
    $manajer = buatPengguna(Peran::MANAJER_AKUNTANSI);

    Livewire::actingAs($manajer)
        ->test(UserManager::class)
        ->call('toggleAktif', $manajer->id_user)
        ->assertHasErrors('akun');

    expect($manajer->fresh()->aktif)->toBeTrue();

    Livewire::actingAs($manajer)
        ->test(UserManager::class)
        ->call('edit', $manajer->id_user)
        ->set('aktif', false)
        ->call('simpan')
        ->assertHasErrors('aktif');

    expect($manajer->fresh()->aktif)->toBeTrue();
});

it('mengubah peran dan menonaktifkan pengguna lain', function () {
    $this->seed(RoleSeeder::class);
    $manajer = buatPengguna(Peran::MANAJER_AKUNTANSI);
    $sales = buatPengguna(Peran::SALES);

    Livewire::actingAs($manajer)
        ->test(UserManager::class)
        ->call('edit', $sales->id_user)
        ->set('id_role', (string) idPeran(Peran::FINANCE))
        ->set('password', '')
        ->set('password_confirmation', '')
        ->call('simpan')
        ->assertHasNoErrors();

    expect($sales->fresh()->role->nama_role)->toBe(Peran::FINANCE->value);
    expect(Hash::check(UserFactory::PASSWORD_DEMO, $sales->fresh()->password_hash))->toBeTrue();

    Livewire::actingAs($manajer)
        ->test(UserManager::class)
        ->call('toggleAktif', $sales->id_user);

    expect($sales->fresh()->aktif)->toBeFalse();
});

it('menolak peran selain Manajer Accounting mengelola pengguna', function () {
    $finance = buatPengguna(Peran::FINANCE);

    $this->actingAs($finance)->get('/admin/pengguna')->assertForbidden();

    Livewire::actingAs($finance)
        ->test(UserManager::class)
        ->assertForbidden();
});
