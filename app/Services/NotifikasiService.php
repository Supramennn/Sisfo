<?php

namespace App\Services;

use App\Enums\Peran;
use App\Models\User;
use App\Notifications\NotifikasiSistem;
use App\Support\Format;
use App\Support\Kedaluwarsa;
use Carbon\CarbonImmutable;

class NotifikasiService
{
    /**
     * @param  Peran|array<int, Peran>  $peran
     */
    public function kirimKePeran(Peran|array $peran, NotifikasiSistem $notifikasi, bool $sekali = false): int
    {
        $daftarPeran = is_array($peran) ? $peran : [$peran];
        $namaPeran = array_map(fn (Peran $item) => $item->value, $daftarPeran);

        $pengguna = User::query()
            ->where('aktif', true)
            ->whereHas('role', fn ($q) => $q->whereIn('nama_role', $namaPeran))
            ->get();

        $terkirim = 0;
        foreach ($pengguna as $user) {
            if ($this->kirimKePengguna($user, $notifikasi, $sekali)) {
                $terkirim++;
            }
        }

        return $terkirim;
    }

    public function kirimKePengguna(User|int $pengguna, NotifikasiSistem $notifikasi, bool $sekali = false): bool
    {
        $user = $pengguna instanceof User
            ? $pengguna
            : User::query()->find($pengguna);

        if (! $user || ! $user->aktif) {
            return false;
        }

        if ($sekali && $this->pernahDikirim($user, $notifikasi->kunci)) {
            return false;
        }

        $user->notify($notifikasi);

        return true;
    }

    public function kirimPeringatanStok(InventoryService $inventory): int
    {
        $tanggal = CarbonImmutable::now()->toDateString();
        $tujuan = [Peran::INVENTORY, Peran::PURCHASING];
        $terkirim = 0;

        foreach ($inventory->peringatanKedaluwarsa() as $baris) {
            $sudahKedaluwarsa = $baris['level'] === Kedaluwarsa::KEDALUWARSA;
            $pesan = "{$baris['nama']} batch {$baris['no_batch']} di {$baris['warehouse']} "
                .($sudahKedaluwarsa ? 'sudah kedaluwarsa.' : "akan kedaluwarsa dalam {$baris['label']}.");

            $terkirim += $this->kirimKePeran(
                $tujuan,
                new NotifikasiSistem(
                    "kedaluwarsa:{$baris['id_batch']}:{$baris['level']}:{$tanggal}",
                    'peringatan_kedaluwarsa',
                    $sudahKedaluwarsa ? 'Batch kedaluwarsa' : 'Batch mendekati kedaluwarsa',
                    $pesan,
                    route('stok.index', absolute: false),
                ),
                true,
            );
        }

        foreach ($inventory->peringatanStokMinimum() as $baris) {
            $terkirim += $this->kirimKePeran(
                $tujuan,
                new NotifikasiSistem(
                    "stok-minimum:{$baris['id_item']}:{$tanggal}",
                    'peringatan_stok_minimum',
                    'Stok di bawah minimum',
                    "Stok {$baris['nama']} tersisa ".Format::qty($baris['stok_pakai'], $baris['satuan_pakai'])
                        .' dari minimum '.Format::qty($baris['stok_min'], $baris['satuan_pakai']).'.',
                    route('stok.index', absolute: false),
                ),
                true,
            );
        }

        return $terkirim;
    }

    private function pernahDikirim(User $pengguna, string $kunci): bool
    {
        return $pengguna->notifications()
            ->where('type', NotifikasiSistem::class)
            ->get()
            ->contains(fn ($notifikasi) => ($notifikasi->data['kunci'] ?? null) === $kunci);
    }
}
