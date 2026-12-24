<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

class LegacySyncService
{
    /**
     * Muat satu berkas CSV hasil ekspor ke tabel cermin legacy.
     *
     * @return int Jumlah baris data yang dimuat.
     */
    public function sinkronkan(string $tabel, string $berkas): int
    {
        $tabel = trim($tabel);

        if (! in_array($tabel, config('legacy.tables', []), true)) {
            throw new RuntimeException("Tabel legacy tidak dikenal: {$tabel}");
        }

        if (! is_file($berkas)) {
            throw new RuntimeException("Berkas ekspor tidak ditemukan: {$berkas}");
        }

        $handle = fopen($berkas, 'rb');

        if ($handle === false) {
            throw new RuntimeException("Berkas ekspor tidak dapat dibaca: {$berkas}");
        }

        try {
            $header = fgetcsv($handle, null, ',', '"', '');

            if ($header === false) {
                throw new RuntimeException("Berkas ekspor kosong: {$berkas}");
            }

            $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $header[0]);
            $kolom = array_map(fn ($nama) => trim((string) $nama), $header);
            $kolomTersedia = Schema::getColumnListing($tabel);

            foreach ($kolom as $namaKolom) {
                if ($namaKolom === '' || ! in_array($namaKolom, $kolomTersedia, true)) {
                    throw new RuntimeException("Kolom tidak dikenal pada {$tabel}: {$namaKolom}");
                }
            }

            if ($kolom === []) {
                throw new RuntimeException("Header kolom kosong pada {$berkas}");
            }

            $total = 0;
            $nomorBaris = 1;

            DB::transaction(function () use ($tabel, $handle, $kolom, &$total, &$nomorBaris) {
                DB::table($tabel)->delete();
                $baris = [];

                while (($data = fgetcsv($handle, null, ',', '"', '')) !== false) {
                    $nomorBaris++;

                    if ($data === [null]) {
                        continue;
                    }

                    if (count($data) !== count($kolom)) {
                        throw new RuntimeException("Jumlah kolom tidak cocok di {$tabel} baris {$nomorBaris}.");
                    }

                    $nilai = [];

                    foreach ($kolom as $indeks => $namaKolom) {
                        $sel = $data[$indeks];
                        $nilai[$namaKolom] = $sel === '\N' ? null : $sel;
                    }

                    $baris[] = $nilai;
                    $total++;

                    if (count($baris) >= 500) {
                        DB::table($tabel)->insert($baris);
                        $baris = [];
                    }
                }

                if ($baris !== []) {
                    DB::table($tabel)->insert($baris);
                }
            });

            return $total;
        } finally {
            fclose($handle);
        }
    }
}
