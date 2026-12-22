<?php

namespace App\Livewire\Pembelian;

use App\Enums\StatusPo;
use App\Livewire\Concerns\PaginasiSenju;
use App\Models\Item;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Services\PurchasingService;
use App\Support\Uang;
use DomainException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use InvalidArgumentException;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
class PurchaseOrderManager extends Component
{
    use PaginasiSenju, WithPagination;

    public string $search = '';

    public string $filterStatus = '';

    public bool $formOpen = false;

    public ?int $editingId = null;

    public string $id_supplier = '';

    public string $tgl_po = '';

    public string $tgl_dibutuhkan = '';

    /** @var array<int, array{id_item: string, qty: string, harga: string}> */
    public array $items = [];

    public function mount(): void
    {
        Gate::authorize('viewAny', PurchaseOrder::class);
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
        Gate::authorize('create', PurchaseOrder::class);
        $this->resetForm();
        $this->tgl_po = now()->toDateString();
        $this->tgl_dibutuhkan = now()->addDay()->toDateString();
        $this->items = [$this->barisKosong()];
        $this->formOpen = true;
    }

    public function edit(int $id): void
    {
        $po = PurchaseOrder::query()->with('items')->findOrFail($id);
        Gate::authorize('update', $po);

        $this->resetValidation();
        $this->editingId = $po->id_po;
        $this->id_supplier = (string) $po->id_supplier;
        $this->tgl_po = $po->tgl_po->toDateString();
        $this->tgl_dibutuhkan = $po->tgl_dibutuhkan->toDateString();
        $this->items = $po->items->map(fn ($item) => [
            'id_item' => (string) $item->id_item,
            'qty' => (string) $item->qty,
            'harga' => (string) $item->harga,
        ])->all();
        $this->formOpen = true;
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

    public function simpanDraft(PurchasingService $service): void
    {
        $po = $this->editingId ? PurchaseOrder::query()->findOrFail($this->editingId) : null;
        Gate::authorize($po ? 'update' : 'create', $po ?? PurchaseOrder::class);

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
            $order = $service->simpanDraft([
                'id_supplier' => $this->id_supplier,
                'tgl_po' => $this->tgl_po,
                'tgl_dibutuhkan' => $this->tgl_dibutuhkan,
                'items' => $this->items,
            ], $po);

            session()->flash('status', $po ? "PO {$order->no_po} berhasil diperbarui." : "PO {$order->no_po} tersimpan sebagai draf.");
            $this->resetForm();
        } catch (DomainException|InvalidArgumentException $e) {
            $this->addError('po', $e->getMessage());
        }
    }

    public function kirim(int $id, PurchasingService $service): void
    {
        $po = PurchaseOrder::query()->findOrFail($id);
        Gate::authorize('kirim', $po);

        try {
            $order = $service->kirim($po);
            session()->flash('status', "PO {$order->no_po} dikirim dan dikunci.");
        } catch (DomainException|InvalidArgumentException $e) {
            $this->addError('po', $e->getMessage());
        }
    }

    public function batalkan(int $id, PurchasingService $service): void
    {
        $po = PurchaseOrder::query()->findOrFail($id);
        Gate::authorize('batalkan', $po);

        try {
            $order = $service->batalkan($po);
            session()->flash('status', "PO {$order->no_po} dibatalkan.");
        } catch (DomainException|InvalidArgumentException $e) {
            $this->addError('po', $e->getMessage());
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
            'tgl_po' => ['required', 'date'],
            'tgl_dibutuhkan' => ['required', 'date', 'after_or_equal:tgl_po'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.id_item' => ['required', 'integer', 'distinct', Rule::exists('items', 'id_item')->where('aktif', true)->whereNull('deleted_at')],
            'items.*.qty' => ['required', 'regex:/^\d{1,9}(\.\d{1,3})?$/'],
            'items.*.harga' => ['required', 'regex:/^\d{1,16}(\.\d{1,2})?$/'],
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
            'tgl_po.required' => 'Tanggal PO wajib diisi.',
            'tgl_po.date' => 'Tanggal PO tidak valid.',
            'tgl_dibutuhkan.required' => 'Tanggal dibutuhkan wajib diisi.',
            'tgl_dibutuhkan.date' => 'Tanggal dibutuhkan tidak valid.',
            'tgl_dibutuhkan.after_or_equal' => 'Tanggal dibutuhkan tidak boleh sebelum tanggal PO.',
            'items.required' => 'PO harus memiliki minimal satu item.',
            'items.min' => 'PO harus memiliki minimal satu item.',
            'items.*.id_item.required' => 'Item wajib dipilih.',
            'items.*.id_item.exists' => 'Item tidak ditemukan atau nonaktif.',
            'items.*.id_item.distinct' => 'Item yang sama tidak boleh dipilih dua kali.',
            'items.*.qty.required' => 'Qty wajib diisi.',
            'items.*.qty.regex' => 'Qty harus angka positif, maksimal 3 desimal, gunakan titik.',
            'items.*.harga.required' => 'Harga wajib diisi.',
            'items.*.harga.regex' => 'Harga harus angka positif, maksimal 2 desimal, gunakan titik.',
        ];
    }

    /**
     * @return array{acuan: string, arah: string}|null
     */
    public function indikatorHarga(int $index): ?array
    {
        $row = $this->items[$index] ?? null;
        if (! $row || empty($row['id_item'])) {
            return null;
        }

        $hargaMentah = trim((string) ($row['harga'] ?? ''));
        if (! preg_match('/^\d{1,16}(\.\d{1,2})?$/', $hargaMentah)) {
            return null;
        }

        $item = Item::query()->find((int) $row['id_item']);
        if (! $item) {
            return null;
        }

        $acuan = Uang::normalisasi((string) $item->harga_beli_terakhir, 2);
        $harga = Uang::normalisasi($hargaMentah, 2);
        $banding = bccomp($harga, $acuan, 2);

        return [
            'acuan' => $acuan,
            'arah' => $banding === 1 ? 'naik' : ($banding === -1 ? 'turun' : 'sama'),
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
     * @return array{id_item: string, qty: string, harga: string}
     */
    private function barisKosong(): array
    {
        return ['id_item' => '', 'qty' => '1', 'harga' => '0'];
    }

    private function resetForm(): void
    {
        $this->reset(['editingId', 'id_supplier', 'tgl_po', 'tgl_dibutuhkan', 'items', 'formOpen']);
        $this->resetValidation();
    }

    public function render()
    {
        $status = StatusPo::tryFrom($this->filterStatus);

        $orders = PurchaseOrder::query()
            ->with(['supplier', 'user'])
            ->withCount('receipts')
            ->when($this->search !== '', fn ($q) => $q->where(function ($sub) {
                $sub->where('no_po', 'like', '%'.$this->search.'%')
                    ->orWhereHas('supplier', fn ($s) => $s->where('nama', 'like', '%'.$this->search.'%'));
            }))
            ->when($status, fn ($q) => $q->where('status', $status->value))
            ->orderByDesc('tgl_po')
            ->orderByDesc('id_po')
            ->paginate(25);

        return view('livewire.pembelian.purchase-order-manager', [
            'orders' => $orders,
            'supplierOptions' => Supplier::query()->orderBy('nama')->get(),
            'itemOptions' => Item::query()->where('aktif', true)->orderBy('nama')->get(),
            'statusOptions' => StatusPo::cases(),
        ]);
    }
}
