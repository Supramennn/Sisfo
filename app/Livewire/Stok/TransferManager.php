<?php

namespace App\Livewire\Stok;

use App\Enums\StatusTransfer;
use App\Livewire\Concerns\PaginasiSenju;
use App\Models\Item;
use App\Models\Transfer;
use App\Models\Warehouse;
use App\Services\InventoryService;
use App\Services\TransferService;
use App\Support\Desimal;
use DomainException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use InvalidArgumentException;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
class TransferManager extends Component
{
    use PaginasiSenju, WithPagination;

    public string $search = '';

    public string $filterStatus = '';

    public bool $formOpen = false;

    public string $wh_asal = '';

    public string $wh_tujuan = '';

    public string $tgl = '';

    /**
     * @var array<int, array{id_item: string, qty: string}>
     */
    public array $lines = [];

    public ?int $detailId = null;

    /**
     * @var array<int|string, string>
     */
    public array $konfirmasiQty = [];

    /**
     * @var array<int|string, string>
     */
    public array $konfirmasiAlasan = [];

    public function mount(): void
    {
        Gate::authorize('viewAny', Transfer::class);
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
        Gate::authorize('create', Transfer::class);

        $this->resetForm();
        $this->tgl = now()->toDateString();
        $this->lines = [$this->barisKosong()];
        $this->formOpen = true;
        $this->detailId = null;
    }

    public function batal(): void
    {
        $this->resetForm();
    }

    public function tambahBaris(): void
    {
        $this->lines[] = $this->barisKosong();
    }

    public function hapusBaris(int $index): void
    {
        if (! array_key_exists($index, $this->lines)) {
            return;
        }

        unset($this->lines[$index]);
        $this->lines = array_values($this->lines);

        if ($this->lines === []) {
            $this->lines = [$this->barisKosong()];
        }
    }

    public function simpan(TransferService $service): void
    {
        Gate::authorize('create', Transfer::class);

        $this->validate($this->rules(), $this->messages());

        $adaKesalahan = false;

        foreach ($this->lines as $index => $line) {
            try {
                $qty = Desimal::normalisasi((string) $line['qty'], 'Qty transfer', 3);

                if (bccomp($qty, '0', 3) !== 1) {
                    throw new InvalidArgumentException('Qty transfer harus lebih dari 0.');
                }
            } catch (InvalidArgumentException $e) {
                $this->addError("lines.{$index}.qty", $e->getMessage());
                $adaKesalahan = true;
            }
        }

        if ($adaKesalahan) {
            return;
        }

        try {
            $items = array_map(fn (array $line) => [
                'id_item' => (int) $line['id_item'],
                'qty' => (string) $line['qty'],
            ], $this->lines);

            $transfer = $service->simpanDraft([
                'wh_asal' => (int) $this->wh_asal,
                'wh_tujuan' => (int) $this->wh_tujuan,
                'tgl' => $this->tgl,
                'items' => $items,
            ]);

            session()->flash('status', "Draf transfer {$transfer->no_transfer} tersimpan. Batch dialokasikan FEFO dan stok belum berkurang.");
            $this->resetForm();
        } catch (DomainException|InvalidArgumentException $e) {
            $this->addError('transfer', $e->getMessage());
        }
    }

    public function bukaDetail(int $id): void
    {
        $transfer = Transfer::query()
            ->with(['items.batch.item', 'warehouseAsal', 'warehouseTujuan', 'user'])
            ->findOrFail($id);

        Gate::authorize('view', $transfer);

        $this->detailId = $transfer->id_transfer;
        $this->formOpen = false;
        $this->konfirmasiQty = [];
        $this->konfirmasiAlasan = [];

        foreach ($transfer->items as $line) {
            $kunci = (int) $line->id_trf_item;
            $qtyAwal = $transfer->status === StatusTransfer::DIKIRIM
                ? (string) $line->qty_kirim
                : (string) $line->qty_terima;

            $this->konfirmasiQty[$kunci] = $this->teksQty($qtyAwal);
            $this->konfirmasiAlasan[$kunci] = (string) ($line->alasan_selisih ?? '');
        }

        $this->resetValidation();
    }

    public function tutupDetail(): void
    {
        $this->detailId = null;
        $this->resetValidation();
    }

    public function kirim(int $id, TransferService $service): void
    {
        $transfer = Transfer::query()->findOrFail($id);
        Gate::authorize('kirim', $transfer);

        try {
            $service->kirim($transfer);
            session()->flash('status', "Transfer {$transfer->no_transfer} dikirim. Stok asal sudah berkurang dan menunggu konfirmasi penerima.");

            if ($this->detailId === $transfer->id_transfer) {
                $this->bukaDetail($transfer->id_transfer);
            }
        } catch (DomainException|InvalidArgumentException $e) {
            $this->addError('transfer', $e->getMessage());
        }
    }

    public function batalkan(int $id, TransferService $service): void
    {
        $transfer = Transfer::query()->findOrFail($id);
        Gate::authorize('batalkan', $transfer);

        try {
            $service->batalkan($transfer);
            session()->flash('status', "Transfer {$transfer->no_transfer} dibatalkan. Stok tidak berubah.");

            if ($this->detailId === $transfer->id_transfer) {
                $this->bukaDetail($transfer->id_transfer);
            }
        } catch (DomainException|InvalidArgumentException $e) {
            $this->addError('transfer', $e->getMessage());
        }
    }

    public function konfirmasi(TransferService $service): void
    {
        if (! $this->detailId) {
            return;
        }

        $transfer = Transfer::query()->with('items')->findOrFail($this->detailId);
        Gate::authorize('konfirmasi', $transfer);

        $rules = [];
        $messages = [];

        foreach ($transfer->items as $line) {
            $kunci = (int) $line->id_trf_item;
            $rules["konfirmasiQty.{$kunci}"] = ['required', 'regex:/^\d{1,9}(\.\d{1,3})?$/'];
            $rules["konfirmasiAlasan.{$kunci}"] = ['nullable', 'string', 'max:255'];
            $messages["konfirmasiQty.{$kunci}.required"] = 'Qty terima wajib diisi.';
            $messages["konfirmasiQty.{$kunci}.regex"] = 'Qty terima harus angka positif, maksimal 3 desimal, gunakan titik.';
            $messages["konfirmasiAlasan.{$kunci}.max"] = 'Alasan selisih maksimal 255 karakter.';
        }

        $this->validate($rules, $messages);

        try {
            $service->konfirmasi($transfer, $this->konfirmasiQty, $this->konfirmasiAlasan);
            session()->flash('status', "Transfer {$transfer->no_transfer} selesai. Stok tujuan sudah bertambah.");
            $this->bukaDetail($transfer->id_transfer);
        } catch (DomainException|InvalidArgumentException $e) {
            $this->addError('konfirmasi', $e->getMessage());
        }
    }

    /**
     * Petunjuk visual saja; service tetap memeriksa alasan wajib saat konfirmasi.
     */
    public function perluAlasan(int $idTrfItem, string $qtyKirim): bool
    {
        $nilai = trim((string) ($this->konfirmasiQty[$idTrfItem] ?? ''));

        if (! preg_match('/^\d{1,9}(\.\d{1,3})?$/', $nilai)) {
            return false;
        }

        return bccomp(bcadd($nilai, '0', 3), bcadd($qtyKirim, '0', 3), 3) === -1;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'wh_asal' => ['required', 'integer', Rule::exists('warehouses', 'id_warehouse')->whereNull('deleted_at')],
            'wh_tujuan' => [
                'required', 'integer', 'different:wh_asal',
                Rule::exists('warehouses', 'id_warehouse')->whereNull('deleted_at'),
            ],
            'tgl' => ['required', 'date'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.id_item' => [
                'required', 'integer', 'distinct',
                Rule::exists('items', 'id_item')->whereNull('deleted_at'),
            ],
            'lines.*.qty' => ['required', 'regex:/^\d{1,9}(\.\d{1,3})?$/'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function messages(): array
    {
        return [
            'wh_asal.required' => 'Lokasi asal wajib dipilih.',
            'wh_asal.exists' => 'Lokasi asal tidak ditemukan.',
            'wh_tujuan.required' => 'Lokasi tujuan wajib dipilih.',
            'wh_tujuan.exists' => 'Lokasi tujuan tidak ditemukan.',
            'wh_tujuan.different' => 'Lokasi asal dan tujuan harus berbeda.',
            'tgl.required' => 'Tanggal transfer wajib diisi.',
            'tgl.date' => 'Tanggal transfer tidak valid.',
            'lines.required' => 'Isi minimal satu item yang akan ditransfer.',
            'lines.min' => 'Isi minimal satu item yang akan ditransfer.',
            'lines.*.id_item.required' => 'Item wajib dipilih.',
            'lines.*.id_item.exists' => 'Item tidak ditemukan.',
            'lines.*.id_item.distinct' => 'Item yang sama tidak boleh dipilih lebih dari sekali.',
            'lines.*.qty.required' => 'Qty transfer wajib diisi.',
            'lines.*.qty.regex' => 'Qty transfer harus angka positif, maksimal 3 desimal, gunakan titik.',
        ];
    }

    /**
     * @return array{id_item: string, qty: string}
     */
    private function barisKosong(): array
    {
        return ['id_item' => '', 'qty' => ''];
    }

    private function resetForm(): void
    {
        $this->reset(['formOpen', 'wh_asal', 'wh_tujuan', 'tgl', 'lines']);
        $this->resetValidation();
    }

    private function teksQty(string $qty): string
    {
        $rapi = rtrim(rtrim($qty, '0'), '.');

        return $rapi === '' || $rapi === '-' ? '0' : $rapi;
    }

    public function render()
    {
        $warehouseOptions = Warehouse::query()->orderBy('nama')->get();
        $itemOptions = Item::query()->orderBy('nama')->get();
        $itemMap = $itemOptions->keyBy('id_item');

        $inventory = app(InventoryService::class);
        $idAsal = $this->formOpen && $this->wh_asal !== '' ? (int) $this->wh_asal : null;
        $barisForm = [];

        if ($this->formOpen) {
            foreach ($this->lines as $index => $line) {
                $idItem = (int) ($line['id_item'] ?? 0);
                $item = $itemMap->get($idItem);

                if (! $item) {
                    $barisForm[$index] = null;

                    continue;
                }

                $barisForm[$index] = [
                    'satuan' => (string) $item->satuan_beli,
                    'stok_asal' => $idAsal ? $inventory->stokTersedia($idAsal, $idItem) : null,
                ];
            }
        }

        $detail = null;

        if ($this->detailId) {
            $detail = Transfer::query()
                ->with(['items.batch.item', 'warehouseAsal', 'warehouseTujuan', 'user'])
                ->find($this->detailId);

            if (! $detail) {
                $this->detailId = null;
            }
        }

        $statusFilter = StatusTransfer::tryFrom($this->filterStatus);

        $transfers = Transfer::query()
            ->with(['warehouseAsal', 'warehouseTujuan', 'user'])
            ->withCount('items')
            ->when($this->search !== '', fn ($q) => $q->where(function ($sub) {
                $sub->where('no_transfer', 'like', '%'.$this->search.'%')
                    ->orWhereHas('warehouseAsal', fn ($w) => $w->where('nama', 'like', '%'.$this->search.'%'))
                    ->orWhereHas('warehouseTujuan', fn ($w) => $w->where('nama', 'like', '%'.$this->search.'%'));
            }))
            ->when($statusFilter, fn ($q) => $q->where('status', $statusFilter->value))
            ->orderByDesc('tgl')
            ->orderByDesc('id_transfer')
            ->paginate(25);

        return view('livewire.stok.transfer-manager', [
            'warehouseOptions' => $warehouseOptions,
            'itemOptions' => $itemOptions,
            'barisForm' => $barisForm,
            'detail' => $detail,
            'transfers' => $transfers,
            'statusOptions' => StatusTransfer::cases(),
        ]);
    }
}
