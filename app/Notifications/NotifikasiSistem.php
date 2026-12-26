<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

class NotifikasiSistem extends Notification
{
    public function __construct(
        public readonly string $kunci,
        public readonly string $kategori,
        public readonly string $judul,
        public readonly string $pesan,
        public readonly ?string $url = null,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array<string, string|null>
     */
    public function toDatabase(object $notifiable): array
    {
        return [
            'kunci' => $this->kunci,
            'kategori' => $this->kategori,
            'judul' => $this->judul,
            'pesan' => $this->pesan,
            'url' => $this->url,
        ];
    }
}
