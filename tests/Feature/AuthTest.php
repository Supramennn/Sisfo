<?php

use App\Enums\Peran;
use App\Models\User;
use Database\Factories\UserFactory;
use Database\Seeders\RoleSeeder;

it('mengarahkan tamu ke halaman masuk', function () {
    $this->get('/dashboard')->assertRedirect('/login');
    $this->get('/master/item')->assertRedirect('/login');
});

it('menampilkan halaman masuk', function () {
    $this->get('/login')->assertOk()->assertSee('Masuk')->assertSee('Nama pengguna');
});

it('menerima login pengguna aktif dan mengarahkan ke dashboard', function () {
    $user = buatPengguna(Peran::INVENTORY, ['nama' => 'Budi Santoso', 'username' => 'budi']);

    $this->post('/login', [
        'username' => 'budi',
        'password' => UserFactory::PASSWORD_DEMO,
    ])->assertRedirect('/dashboard');

    $this->assertAuthenticatedAs($user);
    $this->get('/dashboard')->assertOk()->assertSee('Budi');
});

it('mengizinkan Sales masuk lalu membuka dashboard dan layar penjualan', function () {
    $this->seed(RoleSeeder::class);
    $sales = buatPengguna(Peran::SALES, ['nama' => 'Andi Pratama', 'username' => 'sales']);

    $this->post('/login', [
        'username' => 'sales',
        'password' => UserFactory::PASSWORD_DEMO,
    ])->assertRedirect('/dashboard');

    $this->assertAuthenticatedAs($sales);
    $this->get('/dashboard')->assertOk()->assertSee('Andi Pratama');
    $this->get('/penjualan')->assertOk()->assertSee('Penjualan');
});

it('menolak kata sandi salah dengan pesan generik', function () {
    buatPengguna(Peran::INVENTORY, ['username' => 'budi']);

    $this->followingRedirects()->from('/login')->post('/login', [
        'username' => 'budi',
        'password' => 'salah-total',
    ])->assertSee('Nama pengguna atau kata sandi salah.');

    $this->assertGuest();
});

it('menolak pengguna nonaktif dengan pesan yang sama', function () {
    buatPengguna(Peran::SALES, ['username' => 'nonaktif'])->forceFill(['aktif' => false])->save();

    $this->followingRedirects()->from('/login')->post('/login', [
        'username' => 'nonaktif',
        'password' => UserFactory::PASSWORD_DEMO,
    ])->assertSee('Nama pengguna atau kata sandi salah.');

    $this->assertGuest();
});

it('mengunci percobaan masuk setelah lima kegagalan', function () {
    buatPengguna(Peran::SALES, ['username' => 'andi']);

    for ($i = 0; $i < 5; $i++) {
        $this->post('/login', ['username' => 'andi', 'password' => 'tebakan-'.$i]);
    }

    $this->followingRedirects()->from('/login')->post('/login', [
        'username' => 'andi',
        'password' => UserFactory::PASSWORD_DEMO,
    ])->assertSee('Terlalu banyak percobaan masuk');

    $this->assertGuest();
});

it('keluar dan mengakhiri sesi', function () {
    $user = buatPengguna(Peran::SALES);

    $this->actingAs($user)->post('/logout')->assertRedirect('/login');
    $this->assertGuest();
});

it('memaksa keluar pengguna yang dinonaktifkan saat sesi berjalan', function () {
    $user = User::factory()->peran(Peran::INVENTORY)->create();
    $user->forceFill(['aktif' => false])->save();

    $this->actingAs($user)->get('/dashboard')->assertRedirect('/login');
    $this->assertGuest();
});
