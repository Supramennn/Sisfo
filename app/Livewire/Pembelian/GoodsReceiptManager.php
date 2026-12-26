<?php

namespace App\Livewire\Pembelian;

use App\Enums\StatusPenerimaan;
use App\Enums\StatusPo;
use App\Livewire\Concerns\PaginasiSenju;
use App\Models\GoodsReceipt;
use App\Models\PurchaseOrder;
use App\Models\Warehouse;
use App\Services\ReceiptEvidenceService;
use App\Services\ReceivingService;
use App\Support\Uang;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use InvalidArgumentException;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

#[Layout('layouts.app')]
class GoodsReceiptManager extends Component
{
    use PaginasiSenju, WithFileUploads, WithPagination;

    public string $search = '';

    public bool $formOpen = false;

    public string $id_po = '';

    public string $id_warehouse = '';

    public string $tgl_terima = '';

    public string $no_faktur_supplier = '';

    public string $suhu_terima = '';

    /**
     * @var array<int, array<string, mixed>>
     */
    public array $lines = [];

    public $bukti = null;

    public ?int $detailId = null;

    public string $alasanPenolakan = '';

    public $buktiDetail = null;

    public function mount(): void
    {
        Gate::authorize('viewAny', GoodsReceipt::class);
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedIdPo(mixed $value): void
    {
        $this->resetErrorBag(['penerimaan', 'id_po', 'lines']);

        $po = PurchaseOrder::query()->with(['items.item'])->find((int) $value);

        if (! $po || ! $po->status->bisaDiterima()) {
            $this->lines = [];

            return;
        }

        $sisa = app(ReceivingService::class)->sisaPerItem($po);

        $this->lines = $po->items->map(function ($poItem) use ($sisa) {
            $idItem = (int) $poItem->id_item;

            return [
                'id_item' => $idItem,
                'kode' => $poItem->item->kode,
                'nama' => $poItem->item->nama,
                'satuan' => $poItem->item->satuan_beli,
                'qty_po' => (string) $poItem->qty,
                'sisa' => $sisa[$idItem] ?? (string) $poItem->qty,
                'bisa_ditolak' => bccomp($sisa[$idItem] ?? (string) $poItem->qty, '0', 3) === 1,
                'harga_satuan' => (string) $poItem->harga,
                'qty_diterima' => '0',
                'qty_ditolak' => '0',
                'no_batch' => '',
                'tgl_kedaluwarsa' => '',
                'alasan_tolak' => '',
            ];
        })->values()->all();
    }

    public function bukaForm(): void
    {
        Gate::authorize('create', GoodsReceipt::class);
        $this->resetForm();
        $this->tgl_terima = now()->toDateString();
        $this->formOpen = true;
    }

    public function tolakItem(int $index): void
    {
        if (! array_key_exists($index, $this->lines)) {
            return;
        }

        $this->lines[$index]['qty_diterima'] = '0';
        $this->lines[$index]['qty_ditolak'] = (string) $this->lines[$index]['sisa'];
        $this->resetErrorBag("lines.{$index}.qty_diterima");
        $this->resetErrorBag("lines.{$index}.qty_ditolak");
    }

    public function batal(): void
    {
        $this->resetForm();
    }

    public function simpan(ReceivingService $service): void
    {
        Gate::authorize('create', GoodsReceipt::class);

        $this->validate($this->rules(), $this->messages());

        $adaKesalahan = false;
        $adaIsi = false;

        foreach ($this->lines as $index => $line) {
            $qtyTerima = (string) $line['qty_diterima'];
            $qtyTolak = (string) $line['qty_ditolak'];

            if (bccomp($qtyTerima, '0', 3) === 1 || bccomp($qtyTolak, '0', 3) === 1) {
                $adaIsi = true;
            }

            if (bccomp($qtyTerima, '0', 3) === 1) {
                if (trim((string) ($line['no_batch'] ?? '')) === '') {
                    $this->addError("lines.{$index}.no_batch", 'No. batch wajib diisi untuk item yang diterima.');
                    $adaKesalahan = true;
                }

                if (empty($line['tgl_kedaluwarsa'])) {
                    $this->addError("lines.{$index}.tgl_kedaluwarsa", 'Tanggal kedaluwarsa wajib diisi.');
                    $adaKesalahan = true;
                } else {
                    try {
                        $kedaluwarsa = CarbonImmutable::parse((string) $line['tgl_kedaluwarsa']);
                        $terima = CarbonImmutable::parse($this->tgl_terima);

                        if ($kedaluwarsa->toDateString() <= $terima->toDateString()) {
                            $this->addError("lines.{$index}.tgl_kedaluwarsa", 'Tanggal kedaluwarsa harus setelah tanggal terima.');
                            $adaKesalahan = true;
                        }
                    } catch (\Throwable) {
                        $this->addError("lines.{$index}.tgl_kedaluwarsa", 'Tanggal kedaluwarsa tidak valid.');
                        $adaKesalahan = true;
                    }
                }
            }

            if (bccomp($qtyTolak, '0', 3) === 1 && trim((string) ($line['alasan_tolak'] ?? '')) === '') {
                $this->addError("lines.{$index}.alasan_tolak", 'Alasan penolakan wajib diisi.');
                $adaKesalahan = true;
            }
        }

        if (! $adaIsi) {
            $this->addError('penerimaan', 'Isi minimal satu qty diterima atau ditolak.');
            $adaKesalahan = true;
        }

        if ($adaKesalahan) {
            return;
        }

        try {
            // Penerimaan dan bukti disimpan dalam satu transaksi: bila bukti gagal
            // disimpan, stok, jurnal, dan audit penerimaan ikut dibatalkan.
            $receipt = DB::transaction(function () use ($service) {
                $receipt = $service->simpanPenerimaan([
                    'id_po' => $this->id_po,
                    'id_warehouse' => $this->id_warehouse,
                    'tgl_terima' => $this->tgl_terima,
                    'no_faktur_supplier' => $this->no_faktur_supplier,
                    'suhu_terima' => $this->suhu_terima,
                    'items' => $this->lines,
                ]);

                if ($this->bukti) {
                    app(ReceiptEvidenceService::class)->simpanBukti($receipt, $this->bukti, auth()->user());
                }

                return $receipt;
            });

            $catatanBukti = $this->bukti ? ' Bukti penerimaan tersimpan.' : '';

            if ($receipt->status === StatusPenerimaan::MENUNGGU_APPROVAL) {
                session()->flash('status', "Penerimaan {$receipt->no_gr} disimpan dan menunggu persetujuan Manajer Accounting. Stok, batch, jurnal, dan harga beli terakhir belum berubah.{$catatanBukti}");
            } else {
                session()->flash('status', "Penerimaan {$receipt->no_gr} tersimpan. Stok dan harga beli terakhir diperbarui.{$catatanBukti}");
            }
            $this->resetForm();
        } catch (DomainException|InvalidArgumentException $e) {
            $this->addError('penerimaan', $e->getMessage());
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $evidence = app(ReceiptEvidenceService::class);

        return [
            'bukti' => array_merge(['nullable'], $evidence->aturan()),
            'id_po' => ['required', 'integer', Rule::exists('purchase_orders', 'id_po')],
            'id_warehouse' => ['required', 'integer', Rule::exists('warehouses', 'id_warehouse')->whereNull('deleted_at')],
            'tgl_terima' => ['required', 'date'],
            'no_faktur_supplier' => ['required', 'string', 'max:80'],
            'suhu_terima' => ['required', 'regex:/^-?\d{1,2}(\.\d{1,2})?$/'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.id_item' => ['required', 'integer'],
            'lines.*.qty_diterima' => ['required', 'regex:/^\d{1,9}(\.\d{1,3})?$/'],
            'lines.*.qty_ditolak' => ['required', 'regex:/^\d{1,9}(\.\d{1,3})?$/'],
            'lines.*.no_batch' => ['nullable', 'string', 'max:80'],
            'lines.*.tgl_kedaluwarsa' => ['nullable', 'date'],
            'lines.*.alasan_tolak' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function messages(): array
    {
        return array_merge([
            'id_po.required' => 'PO wajib dipilih.',
            'id_po.exists' => 'PO tidak ditemukan.',
            'id_warehouse.required' => 'Lokasi simpan wajib dipilih.',
            'id_warehouse.exists' => 'Lokasi simpan tidak ditemukan.',
            'tgl_terima.required' => 'Tanggal terima wajib diisi.',
            'tgl_terima.date' => 'Tanggal terima tidak valid.',
            'no_faktur_supplier.required' => 'No. faktur supplier wajib diisi.',
            'no_faktur_supplier.max' => 'No. faktur supplier maksimal 80 karakter.',
            'suhu_terima.required' => 'Suhu terima wajib diisi.',
            'suhu_terima.regex' => 'Suhu terima harus angka, maksimal 2 desimal, gunakan titik.',
            'lines.required' => 'Pilih PO terlebih dahulu.',
            'lines.min' => 'PO tidak memiliki baris item untuk diterima.',
            'lines.*.qty_diterima.required' => 'Qty diterima wajib diisi.',
            'lines.*.qty_diterima.regex' => 'Qty diterima harus angka positif, maksimal 3 desimal, gunakan titik.',
            'lines.*.qty_ditolak.required' => 'Qty ditolak wajib diisi.',
            'lines.*.qty_ditolak.regex' => 'Qty ditolak harus angka positif, maksimal 3 desimal, gunakan titik.',
            'lines.*.no_batch.max' => 'No. batch maksimal 80 karakter.',
            'lines.*.tgl_kedaluwarsa.date' => 'Tanggal kedaluwarsa tidak valid.',
            'lines.*.alasan_tolak.max' => 'Alasan penolakan maksimal 255 karakter.',
        ], app(ReceiptEvidenceService::class)->pesan('bukti'));
    }

    public function suhuMelebihiBatas(): bool
    {
        $suhu = trim($this->suhu_terima);
        if ($suhu === '' || ! preg_match('/^-?\d{1,16}(\.\d+)?$/', $suhu)) {
            return false;
        }

        $batas = (string) config('senju.suhu_terima_maks_c', 5);

        return bccomp(Uang::normalisasi($suhu, 2), Uang::normalisasi($batas, 2), 2) === 1;
    }

    public function bukaDetail(int $id): void
    {
        $receipt = GoodsReceipt::query()->findOrFail($id);
        Gate::authorize('view', $receipt);

        $this->detailId = $id;
        $this->alasanPenolakan = '';
        $this->buktiDetail = null;
        $this->resetValidation(['approval', 'alasanPenolakan', 'buktiDetail']);
    }

    public function tutupDetail(): void
    {
        $this->reset(['detailId', 'alasanPenolakan', 'buktiDetail']);
        $this->resetValidation(['approval', 'alasanPenolakan', 'buktiDetail']);
    }

    public function simpanBuktiDetail(ReceiptEvidenceService $service): void
    {
        $receipt = GoodsReceipt::query()->findOrFail((int) $this->detailId);
        Gate::authorize('unggahBukti', $receipt);

        $this->validate([
            'buktiDetail' => array_merge(['required'], $service->aturan()),
        ], $service->pesan('buktiDetail'));

        try {
            $service->simpanBukti($receipt, $this->buktiDetail, auth()->user());
            $this->reset('buktiDetail');
            session()->flash('status', "Bukti penerimaan {$receipt->no_gr} tersimpan.");
        } catch (DomainException|InvalidArgumentException $e) {
            $this->addError('buktiDetail', $e->getMessage());
        }
    }

    public function hapusBuktiDetail(ReceiptEvidenceService $service): void
    {
        $receipt = GoodsReceipt::query()->findOrFail((int) $this->detailId);
        Gate::authorize('hapusBukti', $receipt);

        try {
            $service->hapusBukti($receipt, auth()->user());
            $this->reset('buktiDetail');
            session()->flash('status', "Bukti penerimaan {$receipt->no_gr} dihapus.");
        } catch (DomainException|InvalidArgumentException $e) {
            $this->addError('buktiDetail', $e->getMessage());
        }
    }

    public function setujui(int $id, ReceivingService $service): void
    {
        $receipt = GoodsReceipt::query()->findOrFail($id);
        Gate::authorize('setujui', $receipt);

        try {
            $service->setujui($receipt, auth()->user());
            session()->flash('status', "Penerimaan {$receipt->no_gr} disetujui. Stok, batch, jurnal, dan harga beli terakhir sudah diperbarui.");
            $this->tutupDetail();
        } catch (DomainException|InvalidArgumentException $e) {
            $this->addError('approval', $e->getMessage());
        }
    }

    public function tolak(int $id, ReceivingService $service): void
    {
        $receipt = GoodsReceipt::query()->findOrFail($id);
        Gate::authorize('tolak', $receipt);

        $this->validate([
            'alasanPenolakan' => ['required', 'string', 'max:255'],
        ], [
            'alasanPenolakan.required' => 'Alasan penolakan penerimaan wajib diisi.',
            'alasanPenolakan.max' => 'Alasan penolakan penerimaan maksimal 255 karakter.',
        ]);

        try {
            $service->tolak($receipt, $this->alasanPenolakan, auth()->user());
            session()->flash('status', "Penerimaan {$receipt->no_gr} ditolak. Tidak ada stok, jurnal, atau harga beli yang berubah.");
            $this->tutupDetail();
        } catch (DomainException|InvalidArgumentException $e) {
            $this->addError('approval', $e->getMessage());
        }
    }

    public function qtyMelebihiSisa(): bool
    {
        foreach ($this->lines as $line) {
            $terima = (string) ($line['qty_diterima'] ?? '0');
            $tolak = (string) ($line['qty_ditolak'] ?? '0');
            $sisa = (string) ($line['sisa'] ?? '0');

            if (! preg_match('/^\d{1,16}(\.\d+)?$/', $terima)
                || ! preg_match('/^\d{1,16}(\.\d+)?$/', $tolak)
                || ! preg_match('/^-?\d{1,16}(\.\d+)?$/', $sisa)) {
                continue;
            }

            $barisMenunggu = bccomp($terima, '0', 3) === 1 && bccomp($terima, $sisa, 3) === 1;

            if (! $barisMenunggu && bccomp(bcadd($terima, $tolak, 3), $sisa, 3) === 1) {
                return true;
            }
        }

        return false;
    }

    public function qtyDiterimaMelebihiSisa(): bool
    {
        foreach ($this->lines as $line) {
            $terima = (string) ($line['qty_diterima'] ?? '0');
            $sisa = (string) ($line['sisa'] ?? '0');

            if (! preg_match('/^\d{1,16}(\.\d+)?$/', $terima)
                || ! preg_match('/^-?\d{1,16}(\.\d+)?$/', $sisa)) {
                continue;
            }

            if (bccomp($terima, '0', 3) === 1 && bccomp($terima, $sisa, 3) === 1) {
                return true;
            }
        }

        return false;
    }

    private function resetForm(): void
    {
        $this->reset(['formOpen', 'id_po', 'id_warehouse', 'tgl_terima', 'no_faktur_supplier', 'suhu_terima', 'lines', 'bukti']);
        $this->resetValidation();
    }

    public function render()
    {
        $poOptions = PurchaseOrder::query()
            ->with('supplier')
            ->whereIn('status', [StatusPo::DIKIRIM->value, StatusPo::SEBAGIAN->value])
            ->orderByDesc('tgl_po')
            ->orderByDesc('id_po')
            ->get();

        $receipts = GoodsReceipt::query()
            ->with(['po.supplier', 'warehouse', 'user', 'approver'])
            ->withCount('items')
            ->when($this->search !== '', fn ($q) => $q->where(function ($sub) {
                $sub->where('no_gr', 'like', '%'.$this->search.'%')
                    ->orWhere('no_faktur_supplier', 'like', '%'.$this->search.'%')
                    ->orWhereHas('po', fn ($p) => $p->where('no_po', 'like', '%'.$this->search.'%')
                        ->orWhereHas('supplier', fn ($s) => $s->where('nama', 'like', '%'.$this->search.'%')));
            }))
            ->orderByDesc('tgl_terima')
            ->orderByDesc('id_gr')
            ->paginate(25);

        $detail = $this->detailId
            ? GoodsReceipt::query()
                ->with(['po.supplier', 'warehouse', 'user', 'approver', 'items.item'])
                ->find($this->detailId)
            : null;

        return view('livewire.pembelian.goods-receipt-manager', [
            'poOptions' => $poOptions,
            'warehouseOptions' => Warehouse::query()->orderBy('nama')->get(),
            'receipts' => $receipts,
            'detail' => $detail,
            'suhuMelebihi' => $this->suhuMelebihiBatas(),
            'qtyMelebihi' => $this->qtyMelebihiSisa(),
            'perluApproval' => $this->qtyDiterimaMelebihiSisa(),
        ]);
    }
}
