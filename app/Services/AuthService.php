<?php

namespace App\Services;

use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

class AuthService
{
    public function lockedFor(string $username, string $ip): int
    {
        $key = $this->key($username, $ip);

        return RateLimiter::tooManyAttempts($key, (int) config('senju.login_max_attempts'))
            ? RateLimiter::availableIn($key)
            : 0;
    }

    public function attempt(string $username, string $password, string $ip): bool
    {
        if ($this->lockedFor($username, $ip) > 0) {
            return false;
        }

        $key = $this->key($username, $ip);
        $user = User::query()->where('username', $username)->first();

        if (! $user || ! $user->aktif || ! Hash::check($password, $user->password_hash)) {
            RateLimiter::hit($key, (int) config('senju.login_decay_detik'));

            return false;
        }

        RateLimiter::clear($key);
        Auth::login($user);
        request()->session()->regenerate();

        return true;
    }

    public function logout(): void
    {
        Auth::logout();
        request()->session()->invalidate();
        request()->session()->regenerateToken();
    }

    public function ubahKataSandi(User $user, string $kataSandiSaatIni, string $kataSandiBaru): void
    {
        if (! Hash::check($kataSandiSaatIni, $user->password_hash)) {
            throw new DomainException('Kata sandi saat ini tidak sesuai.');
        }

        DB::transaction(fn () => $user->forceFill(['password_hash' => $kataSandiBaru])->save());
    }

    private function key(string $username, string $ip): string
    {
        return 'login:'.Str::lower(trim($username)).'|'.$ip;
    }
}
