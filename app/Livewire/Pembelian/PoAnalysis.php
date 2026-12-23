<?php

namespace App\Livewire\Pembelian;

use App\Enums\StatusPo;
use App\Models\Supplier;
use App\Services\PurchaseReportService;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
class PoAnalysis extends Component
{
    public string $id_supplier = '';

    public string $status = '';

    public string $dari = '';

    public string $sampai = '';

    public function mount(): void
    {
        Gate::authorize('lihat-laporan-pembelian');
    }

    public function resetFilter(): void
    {
        $this->reset(['id_supplier', 'status', 'dari', 'sampai']);
    }

    public function render()
    {
        $data = app(PurchaseReportService::class)->analisisPo([
            'id_supplier' => $this->id_supplier,
            'status' => $this->status,
            'dari' => $this->dari,
            'sampai' => $this->sampai,
        ]);

        return view('livewire.pembelian.po-analysis', [
            'data' => $data,
            'supplierOptions' => Supplier::query()->orderBy('nama')->get(),
            'statusOptions' => StatusPo::cases(),
        ]);
    }
}
