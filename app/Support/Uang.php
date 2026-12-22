<?php

namespace App\Support;

final class Uang
{
    /**
     * Pembulatan setengah ke atas ke 2 desimal dilakukan tanpa float.
     */
    public static function kali(string $qty, string $harga): string
    {
        return bcadd(bcmul($qty, $harga, 5), '0.005', 2);
    }

    public static function tambah(string $a, string $b): string
    {
        return bcadd($a, $b, 2);
    }

    public static function normalisasi(string $nilai, int $skala): string
    {
        return bcadd($nilai, '0', $skala);
    }
}
