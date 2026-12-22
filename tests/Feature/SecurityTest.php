<?php

use App\Enums\Peran;
use App\Models\User;

it('mengirim header keamanan pada respons halaman', function () {
    $response = $this->get('/login');

    $response->assertOk();
    $response->assertHeader('X-Content-Type-Options', 'nosniff');
    $response->assertHeader('X-Frame-Options', 'DENY');
    $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
    $response->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');
});

it('memvalidasi field login wajib di server', function () {
    $this->from('/login')->post('/login', ['username' => '', 'password' => ''])
        ->assertRedirect('/login')
        ->assertSessionHasErrors(['username', 'password']);

    $this->assertGuest();
});

it('menyembunyikan hash kata sandi dari serialisasi pengguna', function () {
    $user = buatPengguna(Peran::SALES);
    $array = $user->toArray();

    expect($array)->not->toHaveKey('password_hash');
    expect($array)->not->toHaveKey('remember_token');
    expect((string) $user->password_hash)->not->toContain('Rahasia#12345');
    expect(User::query()->first()->password_hash)->not->toBe('Rahasia#12345');
});

it('menggunakan konfigurasi PB1 dan toleransi opname dari config senju', function () {
    expect(config('senju.pb1_persen'))->toBe('10');
    expect(config('senju.opname_toleransi_persen'))->toBe('2');
    expect(config('senju.kedaluwarsa_peringatan_jam'))->toBe([24, 48]);
});
