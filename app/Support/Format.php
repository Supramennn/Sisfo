<?php

namespace App\Support;

use Carbon\CarbonImmutable;

final class Format
{
    public static function rupiah(string|int|null $value): string
    {
        $value = (string) ($value ?? '0');
        $negative = str_starts_with($value, '-');
        $value = ltrim($value, '-');

        if (! preg_match('/^\d+(\.\d+)?$/', $value)) {
            $value = '0';
        }

        // Pembulatan setengah ke atas ke rupiah penuh tanpa float.
        $whole = bcadd($value, '0.5', 0);

        return ($negative && $whole !== '0' ? '-' : '').'Rp'.self::ribuan($whole);
    }

    public static function qty(string|int|null $value, string $satuan = ''): string
    {
        $value = (string) ($value ?? '0');
        [$whole, $decimal] = array_pad(explode('.', $value, 2), 2, '');
        $decimal = rtrim($decimal, '0');
        $formatted = self::ribuan($whole).($decimal !== '' ? ','.$decimal : '');

        return $satuan !== '' ? $formatted.' '.$satuan : $formatted;
    }

    public static function tanggal(string|\DateTimeInterface|null $value): string
    {
        if ($value === null || $value === '') {
            return '-';
        }

        $tanggal = $value instanceof \DateTimeInterface ? $value : CarbonImmutable::parse($value);

        return $tanggal->day.' '.self::bulanSingkat($tanggal->month).' '.$tanggal->year;
    }

    public static function bulan(int $bulan): string
    {
        return [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
        ][$bulan] ?? (string) $bulan;
    }

    private static function bulanSingkat(int $bulan): string
    {
        return [
            1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr', 5 => 'Mei', 6 => 'Jun',
            7 => 'Jul', 8 => 'Agu', 9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des',
        ][$bulan] ?? (string) $bulan;
    }

    private static function ribuan(string $whole): string
    {
        return preg_replace('/\B(?=(\d{3})+(?!\d))/', '.', ltrim($whole, '0') === '' ? '0' : ltrim($whole, '0')) ?? $whole;
    }
}
