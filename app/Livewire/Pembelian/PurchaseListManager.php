<?php

namespace App\Livewire\Pembelian;

use App\Enums\StatusPurchaseList;
use App\Livewire\Concerns\PaginasiSenju;
use App\Models\Item;
use App\Models\PurchaseList;
use App\Models\Supplier;
use App\Services\PurchaseListService;
use App\Support\Uang;
use DomainException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use InvalidArgumentException;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
class PurchaseListManager extends Component
{
    use PaginasiSenju, WithPagination;

    public string $search = '';

    public string $filterStatus = '';

    public bool $formOpen = false;

    public ?int $editingId = null;

    public ?int $previewId = null;

    public bool $previewForm = false;

    public string $id_supplier = '';

    public string $tgl = '';

    public string $catatan = '';

    /** @var array<int, array{id_item: string, qty: string, harga: string, catatan: string}> */
    public array $items = [];

    public function mount(): void
    {
        Gate::authorize('viewAny', PurchaseList::class);
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedFilterStatus(): void
    {
        $this->resetPage();
    }

    public function bukaForm(): void
    {
        Gate::authorize('create', PurchaseList::class);
        $this->resetForm();
        $this->tgl = now()->toDateString();
        $this->items = [$this->barisKosong()];
        $this->formOpen = true;
        $this->previewId = null;
        $this->previewForm = false;
    }

    public function edit(int $id): void
    {
        $list = PurchaseList::query()->with('items')->findOrFail($id);
        Gate::authorize('update', $list);

        $this->resetValidation();
        $this->editingId = $list->id_purchase_list;
        $this->id_supplier = (string) $list->id_supplier;
        $this->tgl = $list->tgl->toDateString();
        $this->catatan = (string) $list->catatan;
        $this->items = $list->items->map(fn ($item) => [
            'id_item' => (string) $item->id_item,
            'qty' => (string) $item->qty,
            'harga' => (string) $item->harga,
            'catatan' => (string) $item->catatan,
        ])->all();
        $this->formOpen = true;
        $this->previewId = null;
        $this->previewForm = false;
    }

    public function pilihItem(int $index): void
    {
        if (! array_key_exists($index, $this->items)) {
            return;
        }

        $item = Item::query()->find((int) ($this->items[$index]['id_item'] ?? 0));
        if ($item) {
            $this->items[$index]['harga'] = (string) $item->harga_beli_terakhir;
        }
    }

    public function tambahBaris(): void
    {
        $this->items[] = $this->barisKosong();
    }

    public function hapusBaris(int $index): void
    {
        if (! array_key_exists($index, $this->items)) {
            return;
        }

        unset($this->items[$index]);
        $this->items = array_values($this->items);

        if ($this->items === []) {
            $this->items = [$this->barisKosong()];
        }
    }

    public function pratinjauForm(): void
    {
        Gate::authorize('create', PurchaseList::class);
        $this->validate($this->rules(), $this->messages());
        $this->previewForm = true;
        $this->previewId = null;
        $this->formOpen = false;
    }

    public function pratinjau(int $id): void
    {
        $list = PurchaseList::query()->findOrFail($id);
        Gate::authorize('view', $list);

        $this->previewId = $list->id_purchase_list;
        $this->previewForm = false;
        $this->formOpen = false;
    }

    public function tutupPratinjau(): void
    {
        $this->previewId = null;
        $this->previewForm = false;
    }

    public function kembaliKeForm(): void
    {
        $this->previewForm = false;
        $this->previewId = null;
        $this->formOpen = true;
    }

    public function simpanDraft(PurchaseListService $service): void
    {
        $list = $this->editingId ? PurchaseList::query()->findOrFail($this->editingId) : null;
        Gate::authorize($list ? 'update' : 'create', $list ?? PurchaseList::class);

        $this->validate($this->rules(), $this->messages());

        foreach ($this->items as $index => $row) {
            if (bccomp((string) $row['qty'], '0', 3) !== 1) {
                $this->addError("items.{$index}.qty", 'Qty harus lebih dari 0.');
            }
            if (bccomp((string) $row['harga'], '0', 2) !== 1) {
                $this->addError("items.{$index}.harga", 'Harga harus lebih dari 0.');
            }
        }

        if ($this->getErrorBag()->isNotEmpty()) {
            return;
        }

        try {
            $saved = $service->simpanDraft([
                'id_supplier' => $this->id_supplier,
                'tgl' => $this->tgl,
                'catatan' => $this->catatan,
                'items' => $this->items,
            ], $list);

            session()->flash('status', $list
                ? "Purchase list {$saved->no_list} berhasil diperbarui."
                : "Purchase list {$saved->no_list} tersimpan sebagai draft.");
            $this->resetForm();
        } catch (DomainException|InvalidArgumentException $e) {
            $this->addError('purchase_list', $e->getMessage());
        }
    }

    public function posting(int $id, PurchaseListService $service): void
    {
        $list = PurchaseList::query()->findOrFail($id);
        Gate::authorize('posting', $list);

        try {
            $posted = $service->posting($list);
            session()->flash('status', "Purchase list {$posted->no_list} diposting menjadi PO {$posted->po?->no_po}.");
            $this->previewId = $posted->id_purchase_list;
            $this->previewForm = false;
            $this->formOpen = false;
        } catch (DomainException|InvalidArgumentException $e) {
            $this->addError('purchase_list', $e->getMessage());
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
            'id_supplier' => ['required', 'integer', Rule::exists('suppliers', 'id_supplier')->whereNull('deleted_at')],
            'tgl' => ['required', 'date'],
            'catatan' => ['nullable', 'string', 'max:255'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.id_item' => ['required', 'integer', 'distinct', Rule::exists('items', 'id_item')->where('aktif', true)->whereNull('deleted_at')],
            'items.*.qty' => ['required', 'regex:/^\d{1,9}(\.\d{1,3})?$/'],
            'items.*.harga' => ['required', 'regex:/^\d{1,16}(\.\d{1,2})?$/'],
            'items.*.catatan' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function messages(): array
    {
        return [
            'id_supplier.required' => 'Supplier wajib dipilih.',
            'id_supplier.exists' => 'Supplier tidak ditemukan.',
            'tgl.required' => 'Tanggal purchase list wajib diisi.',
            'tgl.date' => 'Tanggal purchase list tidak valid.',
            'items.required' => 'Purchase list harus memiliki minimal satu item.',
            'items.min' => 'Purchase list harus memiliki minimal satu item.',
            'items.*.id_item.required' => 'Item wajib dipilih.',
            'items.*.id_item.exists' => 'Item tidak ditemukan atau nonaktif.',
            'items.*.id_item.distinct' => 'Item yang sama tidak boleh dipilih dua kali.',
            'items.*.qty.required' => 'Qty wajib diisi.',
            'items.*.qty.regex' => 'Qty harus angka positif, maksimal 3 desimal, gunakan titik.',
            'items.*.harga.required' => 'Harga wajib diisi.',
            'items.*.harga.regex' => 'Harga harus angka positif, maksimal 2 desimal, gunakan titik.',
        ];
    }

    public function subtotalBaris(int $index): ?string
    {
        $row = $this->items[$index] ?? null;
        if (! $row) {
            return null;
        }

        $qty = trim((string) ($row['qty'] ?? ''));
        $harga = trim((string) ($row['harga'] ?? ''));

        if (! preg_match('/^\d{1,9}(\.\d{1,3})?$/', $qty) || ! preg_match('/^\d{1,16}(\.\d{1,2})?$/', $harga)) {
            return null;
        }

        return Uang::kali($qty, $harga);
    }

    public function totalSementara(): string
    {
        $total = '0.00';

        foreach (array_keys($this->items) as $index) {
            $subtotal = $this->subtotalBaris($index);
            if ($subtotal !== null) {
                $total = Uang::tambah($total, $subtotal);
            }
        }

        return $total;
    }

    /**
     * @return array{id_item: string, qty: string, harga: string, catatan: string}
     */
    private function barisKosong(): array
    {
        return ['id_item' => '', 'qty' => '1', 'harga' => '0', 'catatan' => ''];
    }

    private function resetForm(): void
    {
        $this->reset(['editingId', 'id_supplier', 'tgl', 'catatan', 'items', 'formOpen']);
        $this->resetValidation();
    }

    public function render()
    {
        $status = StatusPurchaseList::tryFrom($this->filterStatus);
        $preview = $this->previewId
            ? PurchaseList::query()->with(['items.item', 'supplier', 'user', 'po'])->find($this->previewId)
            : null;

        $lists = PurchaseList::query()
            ->with(['supplier', 'user', 'po'])
            ->withCount('items')
            ->when($this->search !== '', fn ($q) => $q->where(function ($sub) {
                $sub->where('no_list', 'like', '%'.$this->search.'%')
                    ->orWhereHas('supplier', fn ($s) => $s->where('nama', 'like', '%'.$this->search.'%'));
            }))
            ->when($status, fn ($q) => $q->where('status', $status->value))
            ->orderByDesc('tgl')
            ->orderByDesc('id_purchase_list')
            ->paginate(25);

        return view('livewire.pembelian.purchase-list-manager', [
            'lists' => $lists,
            'supplierOptions' => Supplier::query()->orderBy('nama')->get(),
            'itemOptions' => Item::query()->where('aktif', true)->orderBy('nama')->get(),
            'statusOptions' => StatusPurchaseList::cases(),
            'previewList' => $preview,
        ]);
    }
}
