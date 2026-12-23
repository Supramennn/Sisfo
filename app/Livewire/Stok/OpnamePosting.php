<?php

namespace App\Livewire\Stok;

use App\Enums\StatusOpname;
use App\Livewire\Concerns\PaginasiSenju;
use App\Models\Opname;
use App\Services\OpnameService;
use DomainException;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
class OpnamePosting extends Component
{
    use PaginasiSenju, WithPagination;

    public string $search = '';

    public string $filterStatus = '';

    public ?int $detailId = null;

    public function mount(): void
    {
        Gate::authorize('viewAny', Opname::class);
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedFilterStatus(): void
    {
        $this->resetPage();
    }

    public function buka(int $id): void
    {
        $opname = Opname::query()->findOrFail($id);
        Gate::authorize('view', $opname);
        $this->detailId = $opname->id_opname;
    }

    public function tutupDetail(): void
    {
        $this->detailId = null;
    }

    public function setujui(int $id, OpnameService $service): void
    {
        $opname = Opname::query()->with('items.item')->findOrFail($id);
        Gate::authorize('setujui', $opname);

        try {
            $service->setujui($opname, auth()->user());
            session()->flash('status', 'Opname disetujui dan diposting. Stok sudah disesuaikan.');
        } catch (DomainException|InvalidArgumentException $e) {
            $this->addError('opname_posting', $e->getMessage());
        }
    }

    public function tolak(int $id, OpnameService $service): void
    {
        $opname = Opname::query()->findOrFail($id);
        Gate::authorize('tolak', $opname);

        try {
            $service->tolak($opname, auth()->user());
            session()->flash('status', 'Opname ditolak dan dikembalikan ke draft untuk dihitung ulang.');
        } catch (DomainException|InvalidArgumentException $e) {
            $this->addError('opname_posting', $e->getMessage());
        }
    }

    public function render()
    {
        $status = StatusOpname::tryFrom($this->filterStatus);

        $opnames = Opname::query()
            ->with(['warehouse', 'user', 'approver'])
            ->withCount('items')
            ->when($this->search !== '', fn ($q) => $q->where(function ($sub) {
                $sub->where('no_opname', 'like', '%'.$this->search.'%')
                    ->orWhereHas('warehouse', fn ($w) => $w->where('nama', 'like', '%'.$this->search.'%'));
            }))
            ->when($status, fn ($q) => $q->where('status', $status->value))
            ->orderByDesc('tgl')
            ->orderByDesc('id_opname')
            ->paginate(25);

        $detail = $this->detailId
            ? Opname::query()->with(['items.item', 'warehouse', 'user', 'approver'])->find($this->detailId)
            : null;

        return view('livewire.stok.opname-posting', [
            'opnames' => $opnames,
            'detail' => $detail,
            'statusOptions' => StatusOpname::cases(),
        ]);
    }
}
