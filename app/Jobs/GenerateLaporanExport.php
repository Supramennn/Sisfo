<?php

namespace App\Jobs;

use App\Exports\LaporanExport;
use App\Services\LaporanEksporService;
use App\Services\ReportService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use Maatwebsite\Excel\Facades\Excel;
use Throwable;

class GenerateLaporanExport implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    /**
     * @param  array{id_periode: int, id_item?: int|null, id_warehouse?: int|null}  $parameter
     */
    public function __construct(
        public int $idUser,
        public string $jenis,
        public string $format,
        public array $parameter,
        public string $token,
    ) {}

    public function handle(ReportService $reports, LaporanEksporService $ekspor): void
    {
        if (! in_array($this->format, ['xlsx', 'pdf'], true)) {
            throw new InvalidArgumentException('Format ekspor tidak dikenal.');
        }

        $laporan = $reports->siapkanEkspor(
            $this->jenis,
            (int) ($this->parameter['id_periode'] ?? 0),
            isset($this->parameter['id_item']) ? (int) $this->parameter['id_item'] : null,
            isset($this->parameter['id_warehouse']) ? (int) $this->parameter['id_warehouse'] : null,
        );

        $disk = (string) config('senju.laporan_disk', 'local');
        $path = "laporan/{$this->idUser}/{$this->token}.{$this->format}";

        if ($this->format === 'xlsx') {
            Excel::store(
                new LaporanExport($laporan['rows'], $laporan['headings'], $laporan['judul_sheet']),
                $path,
                $disk,
            );
        } else {
            $pdf = Pdf::loadView('laporan.pdf', $laporan);
            Storage::disk($disk)->put($path, $pdf->output());
        }

        $ekspor->tandaiSiap($this->idUser, $this->token, $path, $laporan['nama_berkas'].'.'.$this->format);
    }

    public function failed(Throwable $e): void
    {
        app(LaporanEksporService::class)->tandaiGagal($this->idUser, $this->token, 'Laporan gagal dibuat. Silakan coba lagi.');
    }
}
