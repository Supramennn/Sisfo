<?php

namespace App\Livewire\Master;

use App\Enums\ItemKategori;
use App\Livewire\Concerns\PaginasiSenju;
use App\Models\Item;
use App\Services\MasterDataService;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
class ItemManager extends Component
{
    use PaginasiSenju, WithPagination;

    public string $search = '';

    public bool $formOpen = false;

    public ?int $editingId = null;

    public string $kode = '';

    public string $nama = '';

    public string $kategori = '';

    public string $satuan_beli = '';

    public string $satuan_pakai = '';

    public string $konversi = '1';

    public string $shelf_life_hari = '1';

    public string $stok_min = '0';

    public string $harga_beli_terakhir = '0';

    public bool $aktif = true;

    public function mount(): void
    {
        Gate::authorize('viewAny', Item::class);
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function bukaForm(): void
    {
        Gate::authorize('create', Item::class);
        $this->resetForm();
        $this->formOpen = true;
    }

    public function edit(int $id): void
    {
        $item = Item::query()->findOrFail($id);
        Gate::authorize('update', $item);

        $this->editingId = $item->id_item;
        $this->kode = $item->kode;
        $this->nama = $item->nama;
        $this->kategori = $item->kategori->value;
        $this->satuan_beli = $item->satuan_beli;
        $this->satuan_pakai = $item->satuan_pakai;
        $this->konversi = (string) $item->konversi;
        $this->shelf_life_hari = (string) $item->shelf_life_hari;
        $this->stok_min = (string) $item->stok_min;
        $this->harga_beli_terakhir = (string) $item->harga_beli_terakhir;
        $this->aktif = $item->aktif;
        $this->formOpen = true;
    }

    public function simpan(MasterDataService $service): void
    {
        $item = $this->editingId ? Item::query()->findOrFail($this->editingId) : null;
        Gate::authorize($item ? 'update' : 'create', $item ?? Item::class);

        $this->validate();

        if (bccomp($this->konversi, '0', 3) !== 1) {
            $this->addError('konversi', 'Konversi harus lebih dari 0.');

            return;
        }

        $service->simpanItem($this->formData(), $item);
        session()->flash('status', $item ? 'Item berhasil diperbarui.' : 'Item berhasil ditambahkan.');
        $this->resetForm();
    }

    public function hapus(int $id, MasterDataService $service): void
    {
        $item = Item::query()->findOrFail($id);
        Gate::authorize('delete', $item);

        $service->hapusItem($item);
        session()->flash('status', 'Item dihapus.');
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
            'kode' => ['required', 'string', 'max:30', Rule::unique('items', 'kode')->ignore($this->editingId, 'id_item')],
            'nama' => ['required', 'string', 'max:120'],
            'kategori' => ['required', new Enum(ItemKategori::class)],
            'satuan_beli' => ['required', 'string', 'max:20'],
            'satuan_pakai' => ['required', 'string', 'max:20'],
            'konversi' => ['required', 'regex:/^\d{1,9}(\.\d{1,3})?$/'],
            'shelf_life_hari' => ['required', 'integer', 'min:1', 'max:365'],
            'stok_min' => ['required', 'regex:/^\d{1,9}(\.\d{1,3})?$/'],
            'harga_beli_terakhir' => ['required', 'regex:/^\d{1,16}(\.\d{1,2})?$/'],
            'aktif' => ['boolean'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function formData(): array
    {
        return [
            'kode' => $this->kode,
            'nama' => $this->nama,
            'kategori' => $this->kategori,
            'satuan_beli' => $this->satuan_beli,
            'satuan_pakai' => $this->satuan_pakai,
            'konversi' => $this->konversi,
            'shelf_life_hari' => (int) $this->shelf_life_hari,
            'stok_min' => $this->stok_min,
            'harga_beli_terakhir' => $this->harga_beli_terakhir,
            'aktif' => $this->aktif,
        ];
    }

    private function resetForm(): void
    {
        $this->reset(['editingId', 'kode', 'nama', 'kategori', 'satuan_beli', 'satuan_pakai', 'konversi', 'shelf_life_hari', 'stok_min', 'harga_beli_terakhir', 'aktif', 'formOpen']);
        $this->resetValidation();
    }

    public function render()
    {
        $items = Item::query()
            ->when($this->search !== '', fn ($q) => $q->where(function ($sub) {
                $sub->where('nama', 'like', '%'.$this->search.'%')
                    ->orWhere('kode', 'like', '%'.$this->search.'%');
            }))
            ->orderBy('nama')
            ->paginate(25);

        return view('livewire.master.item-manager', [
            'items' => $items,
            'kategoriOptions' => ItemKategori::cases(),
        ]);
    }
}
