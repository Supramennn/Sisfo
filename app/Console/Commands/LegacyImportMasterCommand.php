<?php

namespace App\Console\Commands;

use App\Services\LegacyMasterImportService;
use Illuminate\Console\Command;

class LegacyImportMasterCommand extends Command
{
    protected $signature = 'legacy:import-master';

    protected $description = 'Impor master data Sisfokom dari tabel cermin ke tabel aplikasi baru';

    public function handle(LegacyMasterImportService $service): int
    {
        $hasil = $service->imporSemua();
        $baris = [];

        foreach ($hasil as $tabel => $hitung) {
            $baris[] = [
                $tabel,
                $hitung['baru'],
                $hitung['diperbarui'],
                $hitung['sudah_ada'],
                $hitung['dilewati'],
            ];
        }

        $this->table(
            ['Tabel baru', 'Baru', 'Diperbarui', 'Sudah ada', 'Dilewati'],
            $baris,
        );
        $this->info('Impor master data legacy selesai.');

        return self::SUCCESS;
    }
}
