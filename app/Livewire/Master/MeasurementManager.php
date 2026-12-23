<?php

namespace App\Livewire\Master;

use App\Livewire\Concerns\PaginasiSenju;
use App\Models\Measurement;
use App\Services\MasterDataService;
use DomainException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
class MeasurementManager extends Component
{
    use PaginasiSenju, WithPagination;

    public string $search = '';

    public bool $formOpen = false;

    public ?int $editingId = null;

    public string $kode = '';

    public string $nama = '';

    public string $simbol = '';

    public string $deskripsi = '';

    public bool $aktif = true;

    public function mount(): void
    {
        Gate::authorize('viewAny', Measurement::class);
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function bukaForm(): void
    {
        Gate::authorize('create', Measurement::class);
        $this->resetForm();
        $this->formOpen = true;
    }

    public function edit(int $id): void
    {
        $measurement = Measurement::query()->findOrFail($id);
        Gate::authorize('update', $measurement);

        $this->editingId = $measurement->id_measurement;
        $this->kode = $measurement->kode;
        $this->nama = $measurement->nama;
        $this->simbol = $measurement->simbol;
        $this->deskripsi = (string) $measurement->deskripsi;
        $this->aktif = $measurement->aktif;
        $this->formOpen = true;
    }

    public function simpan(MasterDataService $service): void
    {
        $measurement = $this->editingId ? Measurement::query()->findOrFail($this->editingId) : null;
        Gate::authorize($measurement ? 'update' : 'create', $measurement ?? Measurement::class);

        $this->validate();

        $service->simpanMeasurement([
            'kode' => $this->kode,
            'nama' => $this->nama,
            'simbol' => $this->simbol,
            'deskripsi' => $this->deskripsi,
            'aktif' => $this->aktif,
        ], $measurement);

        session()->flash('status', $measurement ? 'Measurement berhasil diperbarui.' : 'Measurement berhasil ditambahkan.');
        $this->resetForm();
    }

    public function hapus(int $id, MasterDataService $service): void
    {
        $measurement = Measurement::query()->findOrFail($id);
        Gate::authorize('delete', $measurement);

        try {
            $service->hapusMeasurement($measurement);
            session()->flash('status', 'Measurement dihapus.');
        } catch (DomainException $e) {
            $this->addError('measurement', $e->getMessage());
        }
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
            'kode' => ['required', 'string', 'max:20', Rule::unique('measurements', 'kode')->ignore($this->editingId, 'id_measurement')],
            'nama' => ['required', 'string', 'max:80'],
            'simbol' => ['required', 'string', 'max:20'],
            'deskripsi' => ['nullable', 'string', 'max:255'],
            'aktif' => ['boolean'],
        ];
    }

    private function resetForm(): void
    {
        $this->reset(['editingId', 'kode', 'nama', 'simbol', 'deskripsi', 'aktif', 'formOpen']);
        $this->aktif = true;
        $this->resetValidation();
    }

    public function render()
    {
        $measurements = Measurement::query()
            ->when($this->search !== '', fn ($q) => $q->where(function ($sub) {
                $sub->where('kode', 'like', '%'.$this->search.'%')
                    ->orWhere('nama', 'like', '%'.$this->search.'%')
                    ->orWhere('simbol', 'like', '%'.$this->search.'%');
            }))
            ->orderBy('nama')
            ->paginate(25);

        return view('livewire.master.measurement-manager', ['measurements' => $measurements]);
    }
}
