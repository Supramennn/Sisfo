<?php

namespace App\Services;

use App\Jobs\GenerateLaporanExport;
use App\Models\Period;
use App\Notifications\NotifikasiSistem;
use App\Support\Format;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use InvalidArgumentException;

class LaporanEksporService
{
    private const JENIS = ['laba_rugi', 'neraca', 'kartu_stok', 'hpp_menu'];

    private const FORMAT = ['xlsx', 'pdf'];

    public function __construct(private readonly NotifikasiService $notifikasi) {}

    /**
     * @param  array{id_periode: int, id_item?: int|null, id_warehouse?: int|null}  $parameter
     */
    public function ajukan(int $idUser, string $jenis, string $format, array $parameter): string
    {
        if (! in_array($jenis, self::JENIS, true)) {
            throw new InvalidArgumentException('Jenis laporan tidak dikenal.');
        }
        if (! in_array($format, self::FORMAT, true)) {
            throw new InvalidArgumentException('Format ekspor tidak dikenal.');
        }

        $token = (string) Str::uuid();
        $period = Period::query()->find((int) ($parameter['id_periode'] ?? 0));
        $labelPeriode = $period ? Format::bulan($period->bulan).' '.$period->tahun : '';
        $label = trim($this->labelJenis($jenis).' '.$labelPeriode).' ('.$this->labelFormat($format).')';

        $daftar = $this->notifikasi($idUser);
        array_unshift($daftar, [
            'token' => $token,
            'jenis' => $jenis,
            'format' => $format,
            'label' => $label,
            'status' => 'proses',
            'berkas' => null,
            'nama_berkas' => null,
            'pesan' => 'Laporan sedang dibuat...',
            'dibuat' => now()->toDateTimeString(),
        ]);
        $this->simpan($idUser, $daftar);

        GenerateLaporanExport::dispatch($idUser, $jenis, $format, $parameter, $token);

        return $token;
    }

    /**
     * @return array<int, array{token: string, jenis: string, format: string, label: string, status: string, berkas: string|null, nama_berkas: string|null, pesan: string|null, dibuat: string}>
     */
    public function notifikasi(int $idUser): array
    {
        $data = Cache::get($this->kunci($idUser), []);

        return is_array($data) ? array_values($data) : [];
    }

    public function tandaiSiap(int $idUser, string $token, string $berkas, string $namaBerkas): void
    {
        $daftar = $this->notifikasi($idUser);
        $ketemu = false;
        $label = $namaBerkas;

        foreach ($daftar as &$item) {
            if (($item['token'] ?? null) === $token) {
                $item['status'] = 'siap';
                $item['berkas'] = $berkas;
                $item['nama_berkas'] = $namaBerkas;
                $item['pesan'] = 'Laporan siap diunduh.';
                $label = (string) ($item['label'] ?? $namaBerkas);
                $ketemu = true;

                break;
            }
        }
        unset($item);

        if (! $ketemu) {
            array_unshift($daftar, [
                'token' => $token,
                'jenis' => '',
                'format' => pathinfo($namaBerkas, PATHINFO_EXTENSION),
                'label' => $namaBerkas,
                'status' => 'siap',
                'berkas' => $berkas,
                'nama_berkas' => $namaBerkas,
                'pesan' => 'Laporan siap diunduh.',
                'dibuat' => now()->toDateTimeString(),
            ]);
        }

        $this->simpan($idUser, $daftar);

        $this->notifikasi->kirimKePengguna(
            $idUser,
            new NotifikasiSistem(
                'laporan-siap:'.$token,
                'laporan_siap',
                'Laporan siap diunduh',
                "{$label} siap diunduh.",
                route('laporan.index', absolute: false),
            ),
            true,
        );
    }

    public function tandaiGagal(int $idUser, string $token, string $pesan): void
    {
        $daftar = $this->notifikasi($idUser);

        foreach ($daftar as &$item) {
            if (($item['token'] ?? null) === $token) {
                $item['status'] = 'gagal';
                $item['pesan'] = $pesan;

                break;
            }
        }
        unset($item);

        $this->simpan($idUser, $daftar);

        $this->notifikasi->kirimKePengguna(
            $idUser,
            new NotifikasiSistem(
                'laporan-gagal:'.$token,
                'laporan_gagal',
                'Laporan gagal dibuat',
                $pesan,
                route('laporan.index', absolute: false),
            ),
            true,
        );
    }

    /**
     * @return array<string, mixed>|null
     */
    public function cariSiap(int $idUser, string $token): ?array
    {
        foreach ($this->notifikasi($idUser) as $item) {
            if (($item['token'] ?? null) === $token && ($item['status'] ?? null) === 'siap') {
                return $item;
            }
        }

        return null;
    }

    private function labelJenis(string $jenis): string
    {
        return match ($jenis) {
            'laba_rugi' => 'Laba Rugi',
            'neraca' => 'Neraca',
            'kartu_stok' => 'Kartu Stok',
            'hpp_menu' => 'HPP per Menu',
            default => 'Laporan',
        };
    }

    private function labelFormat(string $format): string
    {
        return $format === 'pdf' ? 'PDF' : 'Excel';
    }

    private function kunci(int $idUser): string
    {
        return 'laporan.notifikasi.'.$idUser;
    }

    /**
     * @param  array<int, array<string, mixed>>  $daftar
     */
    private function simpan(int $idUser, array $daftar): void
    {
        $maks = max(1, (int) config('senju.laporan_notifikasi_maks', 10));
        Cache::forever($this->kunci($idUser), array_slice(array_values($daftar), 0, $maks));
    }
}
