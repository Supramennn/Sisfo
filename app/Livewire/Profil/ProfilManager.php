<?php

namespace App\Livewire\Profil;

use App\Services\AuthService;
use DomainException;
use Illuminate\Validation\Rules\Password;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
class ProfilManager extends Component
{
    public string $password_saat_ini = '';

    public string $password = '';

    public string $password_confirmation = '';

    public function simpanKataSandi(AuthService $service): void
    {
        $this->validate([
            'password_saat_ini' => ['required', 'string'],
            'password' => ['required', 'string', 'max:255', Password::defaults(), 'confirmed', 'different:password_saat_ini'],
        ], [], [
            'password_saat_ini' => 'kata sandi saat ini',
            'password' => 'kata sandi baru',
        ]);

        try {
            $service->ubahKataSandi(auth()->user(), $this->password_saat_ini, $this->password);
        } catch (DomainException $e) {
            $this->addError('password_saat_ini', $e->getMessage());

            return;
        }

        $this->reset(['password_saat_ini', 'password', 'password_confirmation']);
        session()->flash('status', 'Kata sandi berhasil diubah.');
    }

    public function render()
    {
        return view('livewire.profil.profil-manager');
    }
}
