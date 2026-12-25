<?php

use App\Enums\Peran;
use App\Livewire\Profil\ProfilManager;
use App\Models\AuditLog;
use App\Models\User;
use Database\Factories\UserFactory;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;

it('menampilkan halaman profil untuk semua peran', function () {
    foreach (Peran::cases() as $peran) {
        $user = buatPengguna($peran, ['nama' => 'Pengguna '.$peran->value]);

        $this->actingAs($user)->get('/profil')
            ->assertOk()
            ->assertSee('Profil Saya')
            ->assertSee('Pengguna '.$peran->value)
            ->assertSee($peran->value);
    }
});

it('mengarahkan tamu dari halaman profil ke login', function () {
    $this->get('/profil')->assertRedirect('/login');
});

it('menampilkan tautan profil di navigasi', function () {
    $user = buatPengguna(Peran::SALES);

    $this->actingAs($user)->get('/dashboard')
        ->assertOk()
        ->assertSee(route('profil.index'));
});

it('mengubah kata sandi sendiri setelah verifikasi kata sandi saat ini', function () {
    $user = buatPengguna(Peran::SALES);
    $hashLama = $user->password_hash;

    Livewire::actingAs($user)
        ->test(ProfilManager::class)
        ->set('password_saat_ini', UserFactory::PASSWORD_DEMO)
        ->set('password', 'SandiBaru#12345')
        ->set('password_confirmation', 'SandiBaru#12345')
        ->call('simpanKataSandi')
        ->assertHasNoErrors()
        ->assertSet('password_saat_ini', '')
        ->assertSet('password', '')
        ->assertSet('password_confirmation', '');

    $user->refresh();
    expect($user->password_hash)->not->toBe($hashLama);
    expect(Hash::check('SandiBaru#12345', $user->password_hash))->toBeTrue();
    expect(Hash::check(UserFactory::PASSWORD_DEMO, $user->password_hash))->toBeFalse();
});

it('menolak perubahan bila kata sandi saat ini salah', function () {
    $user = buatPengguna(Peran::FINANCE);
    $hashLama = $user->password_hash;

    Livewire::actingAs($user)
        ->test(ProfilManager::class)
        ->set('password_saat_ini', 'Salah#12345')
        ->set('password', 'SandiBaru#12345')
        ->set('password_confirmation', 'SandiBaru#12345')
        ->call('simpanKataSandi')
        ->assertHasErrors(['password_saat_ini']);

    expect($user->fresh()->password_hash)->toBe($hashLama);
});

it('memvalidasi kata sandi baru lemah, sama, dan konfirmasi berbeda', function () {
    $user = buatPengguna(Peran::INVENTORY);

    Livewire::actingAs($user)
        ->test(ProfilManager::class)
        ->set('password_saat_ini', UserFactory::PASSWORD_DEMO)
        ->set('password', 'lemah')
        ->set('password_confirmation', 'lemah')
        ->call('simpanKataSandi')
        ->assertHasErrors(['password']);

    Livewire::actingAs($user)
        ->test(ProfilManager::class)
        ->set('password_saat_ini', UserFactory::PASSWORD_DEMO)
        ->set('password', UserFactory::PASSWORD_DEMO)
        ->set('password_confirmation', UserFactory::PASSWORD_DEMO)
        ->call('simpanKataSandi')
        ->assertHasErrors(['password']);

    Livewire::actingAs($user)
        ->test(ProfilManager::class)
        ->set('password_saat_ini', UserFactory::PASSWORD_DEMO)
        ->set('password', 'SandiBaru#12345')
        ->set('password_confirmation', 'SandiBeda#12345')
        ->call('simpanKataSandi')
        ->assertHasErrors(['password']);

    expect(Hash::check(UserFactory::PASSWORD_DEMO, $user->fresh()->password_hash))->toBeTrue();
});

it('tidak membocorkan hash kata sandi ke audit log saat ganti kata sandi', function () {
    $user = buatPengguna(Peran::PURCHASING);

    Livewire::actingAs($user)
        ->test(ProfilManager::class)
        ->set('password_saat_ini', UserFactory::PASSWORD_DEMO)
        ->set('password', 'SandiBaru#12345')
        ->set('password_confirmation', 'SandiBaru#12345')
        ->call('simpanKataSandi')
        ->assertHasNoErrors();

    expect(User::query()->findOrFail($user->id_user)->password_hash)->not->toContain('SandiBaru#12345');
    expect(AuditLog::query()->where('tabel', 'users')->pluck('nilai_baru')->toJson())
        ->not->toContain('password_hash')
        ->not->toContain('SandiBaru#12345');
});
