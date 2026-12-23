<?php

namespace App\Livewire\Pembelian;

use App\Enums\StatusPo;
use App\Livewire\Concerns\PaginasiSenju;
use App\Models\PurchaseOrder;
use App\Services\PurchasingService;
use DomainException;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
class PoPosting extends Component
{
    use PaginasiSenju, WithPagination;

    public string $search = '';

    public string $filterStatus = '';

    public function mount(): void
    {
        Gate::authorize('posting-po');
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedFilterStatus(): void
    {
        $this->resetPage();
    }

    public function posting(int $id, PurchasingService $service): void
    {
        $po = PurchaseOrder::query()->findOrFail($id);
        Gate::authorize('kirim', $po);

        try {
            $hasil = $service->kirim($po);
            session()->flash('status', "PO {$hasil->no_po} berhasil diposting dan dikirim ke supplier.");
        } catch (DomainException|InvalidArgumentException $e) {
            $this->addError('po_posting', $e->getMessage());
        }
    }

    public function render()
    {
        $status = StatusPo::tryFrom($this->filterStatus);

        $orders = PurchaseOrder::query()
            ->with(['supplier', 'user'])
            ->withCount('items')
            ->when($this->search !== '', fn ($q) => $q->where(function ($sub) {
                $sub->where('no_po', 'like', '%'.$this->search.'%')
                    ->orWhereHas('supplier', fn ($s) => $s->where('nama', 'like', '%'.$this->search.'%'));
            }))
            ->when($status, fn ($q) => $q->where('status', $status->value))
            ->orderByDesc('tgl_po')
            ->orderByDesc('id_po')
            ->paginate(25);

        return view('livewire.pembelian.po-posting', [
            'orders' => $orders,
            'statusOptions' => StatusPo::cases(),
        ]);
    }
}
