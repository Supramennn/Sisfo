<?php

namespace App\Console\Commands;

use App\Services\LegacySyncService;
use Illuminate\Console\Command;
use RuntimeException;

class LegacySyncCommand extends Command
{
    protected $signature = 'legacy:sync
        {--path= : Folder CSV hasil ekspor (default config legacy.export_dir)}
        {--tables= : Daftar tabel legacy dipisah koma}';

    protected $description = 'Muat CSV hasil ekspor Sisfokom ke tabel cermin legacy';

    public function handle(LegacySyncService $service): int
    {
        $folder = rtrim((string) ($this->option('path') ?: config('legacy.export_dir')), '/\\');
        $daftarTabel = $this->opsiTabel();

        if ($daftarTabel === []) {
            $this->error("Tidak ada berkas CSV di {$folder}. Jalankan scripts/legacy-export.ps1 dulu.");

            return self::FAILURE;
        }

        $ringkasan = [];

        try {
            foreach ($daftarTabel as $tabel) {
                $berkas = $folder.DIRECTORY_SEPARATOR.$tabel.'.csv';
                $jumlah = $service->sinkronkan($tabel, $berkas);
                $ringkasan[] = [$tabel, $jumlah];
            }
        } catch (RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->table(['Tabel legacy', 'Baris dimuat'], $ringkasan);
        $this->info('Sinkronisasi tabel cermin selesai.');

        return self::SUCCESS;
    }

    /**
     * @return array<int, string>
     */
    private function opsiTabel(): array
    {
        $opsi = $this->option('tables');

        if (is_string($opsi) && trim($opsi) !== '') {
            return array_values(array_filter(array_map('trim', explode(',', $opsi))));
        }

        $folder = rtrim((string) ($this->option('path') ?: config('legacy.export_dir')), '/\\');

        return array_values(array_filter(
            config('legacy.tables', []),
            fn (string $tabel) => is_file($folder.DIRECTORY_SEPARATOR.$tabel.'.csv'),
        ));
    }
}
