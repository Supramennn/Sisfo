<?php

namespace App\Livewire\Pembelian;

use App\Models\Supplier;
use App\Services\PurchaseReportService;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
class ReportPurchaseAging extends Component
{
    public string $id_supplier = '';

    public function mount(): void
    {
        Gate::authorize('lihat-laporan-pembelian');
    }

    public function resetFilter(): void
    {
        $this->reset('id_supplier');
    }

    public function render()
    {
        $data = app(PurchaseReportService::class)->purchaseAging([
            'id_supplier' => $this->id_supplier,
        ]);

        return view('livewire.pembelian.report-purchase-aging', [
            'data' => $data,
            'supplierOptions' => Supplier::query()->orderBy('nama')->get(),
        ]);
    }
}
