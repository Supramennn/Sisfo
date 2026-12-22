<?php

namespace App\Livewire\Laporan;

use App\Models\Item;
use App\Models\Period;
use App\Models\Warehouse;
use App\Services\LaporanEksporService;
use App\Services\ReportService;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
class LaporanManager extends Component
{
    public string $tab = 'laba_rugi';

    public string $idPeriode = '';

    public string $idItem = '';

    public string $idWarehouse = '';

    public function mount(): void
    {
        Gate::authorize('lihat-laporan');

        $sekarang = now();
        $period = Period::query()
            ->where('bulan', $sekarang->month)
            ->where('tahun', $sekarang->year)
            ->first()
            ?? Period::query()->orderByDesc('tahun')->orderByDesc('bulan')->first();

        $this->idPeriode = $period ? (string) $period->id_periode : '';
    }

    public function setTab(string $tab): void
    {
        if (! in_array($tab, ['laba_rugi', 'neraca', 'kartu_stok', 'hpp_menu'], true)) {
            return;
        }

        $this->tab = $tab;
        $this->resetValidation('laporan');
    }

    public function updatedIdPeriode(): void
    {
        $this->resetValidation('laporan');
    }

    public function updatedIdItem(): void
    {
        $this->resetValidation('laporan');
    }

    public function updatedIdWarehouse(): void
    {
        $this->resetValidation('laporan');
    }

    public function eksporExcel(LaporanEksporService $layanan): void
    {
        $this->ajukanEkspor('xlsx', $layanan);
    }

    public function eksporPdf(LaporanEksporService $layanan): void
    {
        $this->ajukanEkspor('pdf', $layanan);
    }

    private function ajukanEkspor(string $format, LaporanEksporService $layanan): void
    {
        Gate::authorize('lihat-laporan');
        $this->resetValidation('laporan');

        $period = Period::query()->find((int) $this->idPeriode);
        if (! $period) {
            $this->addError('laporan', 'Pilih periode laporan terlebih dahulu.');

            return;
        }

        $idItem = null;
        if ($this->tab === 'kartu_stok') {
            $idItem = (int) $this->idItem;
            if (! $idItem || ! Item::query()->whereKey($idItem)->exists()) {
                $this->addError('laporan', 'Pilih item untuk laporan kartu stok.');

                return;
            }
        }

        $idWarehouse = null;
        if ($this->tab === 'kartu_stok' && $this->idWarehouse !== '') {
            $idWarehouse = (int) $this->idWarehouse;
            if (! Warehouse::query()->whereKey($idWarehouse)->exists()) {
                $this->addError('laporan', 'Lokasi simpan tidak ditemukan.');

                return;
            }
        }

        $layanan->ajukan((int) auth()->id(), $this->tab, $format, [
            'id_periode' => $period->id_periode,
            'id_item' => $idItem,
            'id_warehouse' => $idWarehouse,
        ]);

        session()->flash(
            'status',
            'Permintaan ekspor '.($format === 'pdf' ? 'PDF' : 'Excel').' dikirim ke antrean. Laporan dapat diunduh setelah siap.',
        );
    }

    public function render()
    {
        $periods = Period::query()->orderByDesc('tahun')->orderByDesc('bulan')->get();
        $period = $this->idPeriode !== '' ? Period::query()->find((int) $this->idPeriode) : null;
        $items = Item::query()->orderBy('nama')->get();
        $warehouses = Warehouse::query()->orderBy('nama')->get();
        $reports = app(ReportService::class);
        $laporan = null;

        if ($period) {
            $laporan = match ($this->tab) {
                'laba_rugi' => $reports->labaRugi($period),
                'neraca' => $reports->neraca($period),
                'kartu_stok' => $this->idItem !== '' && Item::query()->whereKey((int) $this->idItem)->exists()
                    ? $reports->kartuStok($period, (int) $this->idItem, $this->idWarehouse !== '' ? (int) $this->idWarehouse : null)
                    : null,
                'hpp_menu' => $reports->hppPerMenu($period),
                default => null,
            };
        }

        return view('livewire.laporan.laporan-manager', [
            'periods' => $periods,
            'period' => $period,
            'items' => $items,
            'warehouses' => $warehouses,
            'laporan' => $laporan,
            'notifikasi' => app(LaporanEksporService::class)->notifikasi((int) auth()->id()),
        ]);
    }
}
