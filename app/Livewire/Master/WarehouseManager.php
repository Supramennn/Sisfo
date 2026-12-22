<?php

namespace App\Livewire\Master;

use App\Enums\WarehouseTipe;
use App\Livewire\Concerns\PaginasiSenju;
use App\Models\Warehouse;
use App\Services\MasterDataService;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rules\Enum;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
class WarehouseManager extends Component
{
    use PaginasiSenju, WithPagination;

    public string $search = '';

    public bool $formOpen = false;

    public ?int $editingId = null;

    public string $nama = '';

    public string $tipe = '';

    public function mount(): void
    {
        Gate::authorize('viewAny', Warehouse::class);
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function bukaForm(): void
    {
        Gate::authorize('create', Warehouse::class);
        $this->resetForm();
        $this->formOpen = true;
    }

    public function edit(int $id): void
    {
        $warehouse = Warehouse::query()->findOrFail($id);
        Gate::authorize('update', $warehouse);

        $this->editingId = $warehouse->id_warehouse;
        $this->nama = $warehouse->nama;
        $this->tipe = $warehouse->tipe->value;
        $this->formOpen = true;
    }

    public function simpan(MasterDataService $service): void
    {
        $warehouse = $this->editingId ? Warehouse::query()->findOrFail($this->editingId) : null;
        Gate::authorize($warehouse ? 'update' : 'create', $warehouse ?? Warehouse::class);

        $this->validate();

        $service->simpanWarehouse(['nama' => $this->nama, 'tipe' => $this->tipe], $warehouse);
        session()->flash('status', $warehouse ? 'Lokasi simpan berhasil diperbarui.' : 'Lokasi simpan berhasil ditambahkan.');
        $this->resetForm();
    }

    public function hapus(int $id, MasterDataService $service): void
    {
        $warehouse = Warehouse::query()->findOrFail($id);
        Gate::authorize('delete', $warehouse);
        $service->hapusWarehouse($warehouse);
        session()->flash('status', 'Lokasi simpan dihapus.');
    }

    public function batal(): void
    {
        $this->resetForm();
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'nama' => ['required', 'string', 'max:100'],
            'tipe' => ['required', new Enum(WarehouseTipe::class)],
        ];
    }

    private function resetForm(): void
    {
        $this->reset(['editingId', 'nama', 'tipe', 'formOpen']);
        $this->resetValidation();
    }

    public function render()
    {
        $warehouses = Warehouse::query()
            ->when($this->search !== '', fn ($q) => $q->where('nama', 'like', '%'.$this->search.'%'))
            ->orderBy('nama')
            ->paginate(25);

        return view('livewire.master.warehouse-manager', [
            'warehouses' => $warehouses,
            'tipeOptions' => WarehouseTipe::cases(),
        ]);
    }
}
