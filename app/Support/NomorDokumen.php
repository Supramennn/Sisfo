<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class NomorDokumen
{
    /**
     * Nomor urut dihitung per tahun dokumen, lalu dicek unik agar tidak bentrok saat tahun berganti.
     */
    public static function berikutnya(string $prefix, string $tabel, string $kolom, string $kolomTanggal, string $tanggal): string
    {
        $tahun = CarbonImmutable::parse($tanggal)->year;
        $awal = sprintf('%04d-01-01', $tahun);
        $akhir = sprintf('%04d-12-31', $tahun);

        $nomorTahunIni = DB::table($tabel)
            ->whereBetween($kolomTanggal, [$awal, $akhir])
            ->pluck($kolom);

        $tertinggi = 0;
        $pola = '/^'.preg_quote($prefix, '/').'-(\d+)$/';

        foreach ($nomorTahunIni as $nomor) {
            if (preg_match($pola, (string) $nomor, $cocok)) {
                $tertinggi = max($tertinggi, (int) $cocok[1]);
            }
        }

        $urut = $tertinggi + 1;

        do {
            $kode = $prefix.'-'.str_pad((string) $urut, 4, '0', STR_PAD_LEFT);
            $urut++;
        } while (DB::table($tabel)->where($kolom, $kode)->exists());

        return $kode;
    }
}
