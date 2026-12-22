<?php

namespace App\Livewire\Stok;

use App\Enums\JenisWaste;
use App\Livewire\Concerns\PaginasiSenju;
use App\Models\Batch;
use App\Models\Warehouse;
use App\Models\Waste;
use App\Services\WasteService;
use App\Support\Desimal;
use App\Support\Format;
use App\Support\Uang;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use InvalidArgumentException;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
class WasteManager extends Component
{
    use PaginasiSenju, WithPagination;

    public bool $formOpen = false;

    public string $id_warehouse = '';

    public string $tgl = '';

    public string $id_batch = '';

    public string $jenis = '';

    public string $qty = '';

    public string $catatan = '';

    public function mount(): void
    {
        Gate::authorize('viewAny', Waste::class);
    }

    public function bukaForm(): void
    {
        Gate::authorize('create', Waste::class);

        $this->resetForm();
        $this->tgl = now()->toDateString();
        $this->formOpen = true;
    }

    public function batal(): void
    {
        $this->resetForm();
    }

    public function updatedIdWarehouse(): void
    {
        $this->id_batch = '';
        $this->resetErrorBag(['id_warehouse', 'id_batch']);
    }

    public function simpan(WasteService $service): void
    {
        Gate::authorize('create', Waste::class);

        $this->validate([
            'id_warehouse' => ['required', 'integer', Rule::exists('warehouses', 'id_warehouse')->whereNull('deleted_at')],
            'tgl' => ['required', 'date'],
            'id_batch' => ['required', 'integer', Rule::exists('batches', 'id_batch')],
            'jenis' => ['required', Rule::enum(JenisWaste::class)],
            'qty' => ['required', 'regex:/^\d{1,9}(\.\d{1,3})?$/'],
            'catatan' => ['required', 'string', 'max:255'],
        ], [
            'id_warehouse.required' => 'Lokasi simpan wajib dipilih.',
            'id_warehouse.exists' => 'Lokasi simpan tidak ditemukan.',
            'tgl.required' => 'Tanggal waste wajib diisi.',
            'tgl.date' => 'Tanggal waste tidak valid.',
            'id_batch.required' => 'Batch wajib dipilih.',
            'id_batch.exists' => 'Batch tidak ditemukan.',
            'jenis.required' => 'Jenis waste wajib dipilih.',
            'jenis.enum' => 'Jenis waste tidak valid.',
            'qty.required' => 'Qty waste wajib diisi.',
            'qty.regex' => 'Qty waste harus angka positif, maksimal 3 desimal, gunakan titik.',
            'catatan.required' => 'Alasan waste wajib diisi.',
            'catatan.max' => 'Alasan waste maksimal 255 karakter.',
        ]);

        try {
            $qty = Desimal::normalisasi($this->qty, 'Qty waste', 3);

            if (bccomp($qty, '0', 3) !== 1) {
                throw new InvalidArgumentException('Qty waste harus lebih dari 0.');
            }
        } catch (InvalidArgumentException $e) {
            $this->addError('qty', $e->getMessage());

            return;
        }

        try {
            $waste = $service->catat([
                'tgl' => $this->tgl,
                'id_warehouse' => (int) $this->id_warehouse,
                'catatan' => $this->catatan,
                'items' => [[
                    'id_batch' => (int) $this->id_batch,
                    'jenis' => $this->jenis,
                    'qty' => $this->qty,
                ]],
            ]);

            session()->flash('status', 'Waste tercatat. Stok batch berkurang dan nilai kerugian '.Format::rupiah($waste->totalNilai()).'.');
            $this->resetForm();
        } catch (DomainException|InvalidArgumentException $e) {
            $this->addError('waste', $e->getMessage());
        }
    }

    public function estimasiNilai(): string
    {
        $qtyMentah = trim($this->qty);

        if ($this->id_batch === '' || ! preg_match('/^\d{1,9}(\.\d{1,3})?$/', $qtyMentah)) {
            return '0.00';
        }

        $qty = bcadd($qtyMentah, '0', 3);

        if (bccomp($qty, '0', 3) !== 1) {
            return '0.00';
        }

        $batch = Batch::query()->find((int) $this->id_batch);

        if (! $batch) {
            return '0.00';
        }

        return Uang::kali($qty, (string) $batch->harga_satuan);
    }

    private function resetForm(): void
    {
        $this->reset(['formOpen', 'id_warehouse', 'tgl', 'id_batch', 'jenis', 'qty', 'catatan']);
        $this->resetValidation();
    }

    public function render()
    {
        $idWarehouse = ctype_digit($this->id_warehouse) ? (int) $this->id_warehouse : null;

        $batchOptions = collect();

        if ($idWarehouse) {
            $batchOptions = DB::table('stock_balances as sb')
                ->join('batches as b', 'b.id_batch', '=', 'sb.id_batch')
                ->join('items as i', 'i.id_item', '=', 'b.id_item')
                ->where('sb.id_warehouse', $idWarehouse)
                ->where('sb.qty', '>', 0)
                ->whereNull('i.deleted_at')
                ->orderBy('i.nama')
                ->orderBy('b.tgl_kedaluwarsa')
                ->orderBy('b.tgl_terima')
                ->select([
                    'b.id_batch', 'b.no_batch', 'b.tgl_kedaluwarsa',
                    'b.harga_satuan', 'sb.qty',
                    'i.id_item', 'i.kode', 'i.nama', 'i.satuan_beli',
                ])
                ->get();
        }

        $wastes = Waste::query()
            ->with(['warehouse', 'user', 'items.batch.item'])
            ->orderByDesc('tgl')
            ->orderByDesc('id_waste')
            ->paginate(25);

        return view('livewire.stok.waste-manager', [
            'warehouseOptions' => Warehouse::query()->orderBy('nama')->get(),
            'jenisOptions' => JenisWaste::cases(),
            'batchOptions' => $batchOptions,
            'wastes' => $wastes,
            'estimasiNilai' => $this->estimasiNilai(),
        ]);
    }
}
