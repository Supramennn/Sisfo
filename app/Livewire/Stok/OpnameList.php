<?php

namespace App\Livewire\Stok;

use App\Livewire\Concerns\PaginasiSenju;
use App\Models\Opname;
use App\Models\Warehouse;
use App\Services\StockReportService;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
class OpnameList extends Component
{
    use PaginasiSenju, WithPagination;

    public string $id_warehouse = '';

    public string $dari = '';

    public string $sampai = '';

    public ?int $detailItem = null;

    public ?int $detailWarehouse = null;

    public function mount(): void
    {
        Gate::authorize('viewAny', Opname::class);
        $this->dari = now()->startOfMonth()->toDateString();
        $this->sampai = now()->toDateString();
    }

    public function resetFilter(): void
    {
        $this->reset(['id_warehouse', 'detailItem', 'detailWarehouse']);
        $this->dari = now()->startOfMonth()->toDateString();
        $this->sampai = now()->toDateString();
        $this->resetPage();
    }

    public function pilihDetail(int $idItem, int $idWarehouse): void
    {
        Gate::authorize('viewAny', Opname::class);
        $this->detailItem = $idItem;
        $this->detailWarehouse = $idWarehouse;
    }

    public function tutupDetail(): void
    {
        $this->detailItem = null;
        $this->detailWarehouse = null;
    }

    public function render()
    {
        $service = app(StockReportService::class);
        $galat = null;

        try {
            $data = $service->laporanOpname([
                'id_warehouse' => $this->id_warehouse,
                'dari' => $this->dari,
                'sampai' => $this->sampai,
            ]);
        } catch (InvalidArgumentException $e) {
            $galat = $e->getMessage();
            $data = [
                'dari' => $this->dari,
                'sampai' => $this->sampai,
                'rows' => [],
                'totals' => ['opening' => '0.000', 'in' => '0.000', 'stock' => '0.000', 'out' => '0.000'],
            ];
        }

        $detailRows = [];
        $detailJudul = null;

        if ($this->detailItem && $this->detailWarehouse && $galat === null) {
            $detailRows = $service->mutasiRincian($this->detailItem, $this->detailWarehouse, $data['dari'], $data['sampai']);

            foreach ($data['rows'] as $row) {
                if ($row['id_item'] === $this->detailItem && $row['id_warehouse'] === $this->detailWarehouse) {
                    $detailJudul = $row['kode'].' - '.$row['nama'].' di '.$row['warehouse'];
                    break;
                }
            }
        }

        return view('livewire.stok.opname-list', [
            'data' => $data,
            'galat' => $galat,
            'warehouseOptions' => Warehouse::query()->orderBy('nama')->get(),
            'detailRows' => $detailRows,
            'detailJudul' => $detailJudul,
        ]);
    }
}
