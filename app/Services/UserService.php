<?php

namespace App\Services;

use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;

class UserService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function buatUser(array $data): User
    {
        return DB::transaction(fn () => User::create([
            'id_role' => $data['id_role'],
            'nama' => $data['nama'],
            'username' => $data['username'],
            'password_hash' => $data['password'],
            'aktif' => (bool) ($data['aktif'] ?? true),
        ]));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function ubahUser(User $user, array $data): User
    {
        $attributes = [
            'id_role' => $data['id_role'],
            'nama' => $data['nama'],
            'username' => $data['username'],
            'aktif' => (bool) ($data['aktif'] ?? true),
        ];

        if (! empty($data['password'])) {
            $attributes['password_hash'] = $data['password'];
        }

        return DB::transaction(fn () => tap($user)->update($attributes));
    }

    public function ubahAktif(User $user, bool $aktif, User $pelaku): User
    {
        if ($user->is($pelaku) && ! $aktif) {
            throw new DomainException('Anda tidak dapat menonaktifkan akun sendiri.');
        }

        return DB::transaction(fn () => tap($user)->update(['aktif' => $aktif]));
    }
}
