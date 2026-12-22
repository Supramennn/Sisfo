<?php

namespace App\Livewire\Master;

use App\Livewire\Concerns\PaginasiSenju;
use App\Models\Supplier;
use App\Services\MasterDataService;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
class SupplierManager extends Component
{
    use PaginasiSenju, WithPagination;

    public string $search = '';

    public bool $formOpen = false;

    public ?int $editingId = null;

    public string $nama = '';

    public string $kontak = '';

    public string $alamat = '';

    public string $termin_hari = '0';

    public function mount(): void
    {
        Gate::authorize('viewAny', Supplier::class);
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function bukaForm(): void
    {
        Gate::authorize('create', Supplier::class);
        $this->resetForm();
        $this->formOpen = true;
    }

    public function edit(int $id): void
    {
        $supplier = Supplier::query()->findOrFail($id);
        Gate::authorize('update', $supplier);

        $this->editingId = $supplier->id_supplier;
        $this->nama = $supplier->nama;
        $this->kontak = (string) $supplier->kontak;
        $this->alamat = (string) $supplier->alamat;
        $this->termin_hari = (string) $supplier->termin_hari;
        $this->formOpen = true;
    }

    public function simpan(MasterDataService $service): void
    {
        $supplier = $this->editingId ? Supplier::query()->findOrFail($this->editingId) : null;
        Gate::authorize($supplier ? 'update' : 'create', $supplier ?? Supplier::class);

        $this->validate();

        $service->simpanSupplier([
            'nama' => $this->nama,
            'kontak' => $this->kontak !== '' ? $this->kontak : null,
            'alamat' => $this->alamat !== '' ? $this->alamat : null,
            'termin_hari' => (int) $this->termin_hari,
        ], $supplier);

        session()->flash('status', $supplier ? 'Supplier berhasil diperbarui.' : 'Supplier berhasil ditambahkan.');
        $this->resetForm();
    }

    public function hapus(int $id, MasterDataService $service): void
    {
        $supplier = Supplier::query()->findOrFail($id);
        Gate::authorize('delete', $supplier);
        $service->hapusSupplier($supplier);
        session()->flash('status', 'Supplier dihapus.');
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
            'nama' => ['required', 'string', 'max:120'],
            'kontak' => ['nullable', 'string', 'max:120'],
            'alamat' => ['nullable', 'string', 'max:1000'],
            'termin_hari' => ['required', 'integer', 'min:0', 'max:365'],
        ];
    }

    private function resetForm(): void
    {
        $this->reset(['editingId', 'nama', 'kontak', 'alamat', 'termin_hari', 'formOpen']);
        $this->resetValidation();
    }

    public function render()
    {
        $suppliers = Supplier::query()
            ->when($this->search !== '', fn ($q) => $q->where('nama', 'like', '%'.$this->search.'%'))
            ->orderBy('nama')
            ->paginate(25);

        return view('livewire.master.supplier-manager', ['suppliers' => $suppliers]);
    }
}
