<?php

namespace App\Livewire\Notifikasi;

use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

class NotifikasiBell extends Component
{
    public function tandaiDibaca(string $id): void
    {
        $notifikasi = $this->notifikasiMilikPengguna($id);

        if ($notifikasi && $notifikasi->read_at === null) {
            $notifikasi->markAsRead();
        }
    }

    public function buka(string $id): void
    {
        $notifikasi = $this->notifikasiMilikPengguna($id);

        if (! $notifikasi) {
            return;
        }

        if ($notifikasi->read_at === null) {
            $notifikasi->markAsRead();
        }

        $url = $notifikasi->data['url'] ?? null;
        if (is_string($url) && str_starts_with($url, '/') && ! str_starts_with($url, '//')) {
            $this->redirect($url);
        }
    }

    public function tandaiSemuaDibaca(): void
    {
        $user = Auth::user();

        if ($user) {
            $user->unreadNotifications()->update(['read_at' => now()]);
        }
    }

    public function render()
    {
        $user = Auth::user();
        $notifikasi = collect();
        $jumlahBelumDibaca = 0;

        if ($user) {
            $notifikasi = $user->notifications()
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->limit(12)
                ->get();
            $jumlahBelumDibaca = $user->unreadNotifications()->count();
        }

        return view('livewire.notifikasi.notifikasi-bell', [
            'notifikasi' => $notifikasi,
            'jumlahBelumDibaca' => $jumlahBelumDibaca,
        ]);
    }

    private function notifikasiMilikPengguna(string $id): ?DatabaseNotification
    {
        $user = Auth::user();

        if (! $user) {
            return null;
        }

        return $user->notifications()->whereKey($id)->first();
    }
}
