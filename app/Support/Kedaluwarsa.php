<?php

namespace App\Support;

use Carbon\CarbonImmutable;

/**
 * Tanggal kedaluwarsa batch disimpan sebagai DATE, jadi batch dianggap berakhir pada akhir hari tersebut.
 */
final class Kedaluwarsa
{
    public const KEDALUWARSA = 'KEDALUWARSA';

    public const KRITIS = 'KRITIS';

    public const PERINGATAN = 'PERINGATAN';

    public const AMAN = 'AMAN';

    /**
     * @return array{level: string, jam: int}
     */
    public static function status(string|\DateTimeInterface $tglKedaluwarsa, ?CarbonImmutable $sekarang = null): array
    {
        $sekarang = $sekarang ? CarbonImmutable::instance($sekarang) : CarbonImmutable::now();
        $berakhir = ($tglKedaluwarsa instanceof \DateTimeInterface
            ? CarbonImmutable::instance($tglKedaluwarsa)
            : CarbonImmutable::parse($tglKedaluwarsa))->endOfDay();

        if ($berakhir->lessThan($sekarang)) {
            return ['level' => self::KEDALUWARSA, 'jam' => 0];
        }

        $detik = $berakhir->getTimestamp() - $sekarang->getTimestamp();
        [$dekat, $jauh] = self::ambangJam();

        if ($detik < $dekat * 3600) {
            return ['level' => self::KRITIS, 'jam' => max(1, (int) ceil($detik / 3600))];
        }

        if ($detik < $jauh * 3600) {
            return ['level' => self::PERINGATAN, 'jam' => max(1, (int) ceil($detik / 3600))];
        }

        return ['level' => self::AMAN, 'jam' => 0];
    }

    public static function label(string $level, int $jam): string
    {
        return match ($level) {
            self::KEDALUWARSA => 'Kedaluwarsa',
            self::KRITIS, self::PERINGATAN => $jam.' jam',
            default => '',
        };
    }

    public static function badgeClass(string $level): string
    {
        return match ($level) {
            self::KEDALUWARSA, self::KRITIS => 'badge-danger',
            self::PERINGATAN => 'badge-warning',
            default => 'badge-muted',
        };
    }

    public static function ambangJamMaksimum(): int
    {
        return self::ambangJam()[1];
    }

    /**
     * @return array{0: int, 1: int}
     */
    private static function ambangJam(): array
    {
        $nilai = array_values(array_filter(
            array_map('intval', (array) config('senju.kedaluwarsa_peringatan_jam', [24, 48])),
            fn (int $jam) => $jam > 0
        ));

        if ($nilai === []) {
            return [24, 48];
        }

        sort($nilai);

        return [min($nilai), max($nilai)];
    }
}
