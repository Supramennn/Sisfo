<?php

namespace App\Livewire\Stok;

use App\Enums\StatusOpname;
use App\Livewire\Concerns\PaginasiSenju;
use App\Models\Opname;
use App\Models\Warehouse;
use App\Services\OpnameService;
use DomainException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use InvalidArgumentException;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
class OpnameManager extends Component
{
    use PaginasiSenju, WithPagination;

    public bool $formOpen = false;

    public string $id_warehouse = '';

    public string $tgl = '';

    public ?int $detailId = null;

    /**
     * @var array<int|string, string>
     */
    public array $qtyFisik = [];

    public function mount(): void
    {
        Gate::authorize('viewAny', Opname::class);
    }

    public function bukaForm(): void
    {
        Gate::authorize('create', Opname::class);

        $this->reset(['formOpen', 'id_warehouse', 'tgl', 'detailId', 'qtyFisik']);
        $this->resetValidation();
        $this->tgl = now()->toDateString();
        $this->formOpen = true;
    }

    public function batal(): void
    {
        $this->reset(['formOpen', 'id_warehouse', 'tgl']);
        $this->resetValidation();
    }

    public function mulai(OpnameService $service): void
    {
        Gate::authorize('create', Opname::class);

        $this->validate([
            'id_warehouse' => ['required', 'integer', Rule::exists('warehouses', 'id_warehouse')->whereNull('deleted_at')],
            'tgl' => ['required', 'date'],
        ], [
            'id_warehouse.required' => 'Lokasi simpan wajib dipilih.',
            'id_warehouse.exists' => 'Lokasi simpan tidak ditemukan.',
            'tgl.required' => 'Tanggal opname wajib diisi.',
            'tgl.date' => 'Tanggal opname tidak valid.',
        ]);

        try {
            $opname = $service->mulai([
                'id_warehouse' => (int) $this->id_warehouse,
                'tgl' => $this->tgl,
                'id_user' => auth()->id(),
            ]);

            session()->flash('status', 'Sesi opname dimulai. Isi qty fisik setiap item.');
            $this->formOpen = false;
            $this->buka($opname->id_opname);
        } catch (DomainException|InvalidArgumentException $e) {
            $this->addError('opname', $e->getMessage());
        }
    }

    public function buka(int $id): void
    {
        $opname = Opname::query()
            ->with(['items.item', 'warehouse', 'user', 'approver'])
            ->findOrFail($id);

        Gate::authorize('view', $opname);

        $this->detailId = $opname->id_opname;
        $this->formOpen = false;
        $this->muatQtyFisik($opname);
        $this->resetValidation();
    }

    public function tutupDetail(): void
    {
        $this->detailId = null;
        $this->qtyFisik = [];
        $this->resetValidation();
    }

    public function simpanDraft(OpnameService $service): void
    {
        if (! $this->detailId) {
            return;
        }

        $opname = Opname::query()->with('items.item')->findOrFail($this->detailId);
        Gate::authorize('update', $opname);

        $this->validasiQtyFisik($opname);

        try {
            $service->simpanDraft($opname, $this->qtyFisik);
            session()->flash('status', 'Draf opname disimpan.');
            $this->buka($opname->id_opname);
        } catch (DomainException|InvalidArgumentException $e) {
            $this->addError('opname', $e->getMessage());
        }
    }

    public function ajukan(OpnameService $service): void
    {
        if (! $this->detailId) {
            return;
        }

        $opname = Opname::query()->with('items.item')->findOrFail($this->detailId);
        Gate::authorize('ajukan', $opname);

        $this->validasiQtyFisik($opname);

        try {
            $service->simpanDraft($opname, $this->qtyFisik);
            $hasil = $service->ajukan($opname->fresh('items'));

            session()->flash('status', $hasil->status === StatusOpname::MENUNGGU_APPROVAL
                ? 'Opname diajukan. Ada selisih di atas toleransi, menunggu persetujuan Manajer Accounting.'
                : 'Opname selesai. Stok sudah disesuaikan.');

            $this->buka($hasil->id_opname);
        } catch (DomainException|InvalidArgumentException $e) {
            $this->addError('opname', $e->getMessage());
        }
    }

    public function setujui(int $id, OpnameService $service): void
    {
        $opname = Opname::query()
            ->with(['items.item', 'warehouse', 'user', 'approver'])
            ->findOrFail($id);

        Gate::authorize('setujui', $opname);

        try {
            $service->setujui($opname, auth()->user());
            session()->flash('status', 'Opname disetujui. Stok sudah disesuaikan.');
            $this->buka($id);
        } catch (DomainException|InvalidArgumentException $e) {
            $this->addError('opname', $e->getMessage());
        }
    }

    public function tolak(int $id, OpnameService $service): void
    {
        $opname = Opname::query()->with(['items.item', 'warehouse', 'user', 'approver'])->findOrFail($id);
        Gate::authorize('tolak', $opname);

        try {
            $service->tolak($opname, auth()->user());
            session()->flash('status', 'Opname ditolak. Status kembali draf untuk dihitung ulang; stok belum berubah.');
            $this->buka($id);
        } catch (DomainException|InvalidArgumentException $e) {
            $this->addError('opname', $e->getMessage());
        }
    }

    private function muatQtyFisik(Opname $opname): void
    {
        $this->qtyFisik = [];

        foreach ($opname->items as $item) {
            $this->qtyFisik[(int) $item->id_opname_item] = $this->teksQty((string) $item->qty_fisik);
        }
    }

    private function validasiQtyFisik(Opname $opname): void
    {
        $rules = [];
        $messages = [];

        foreach ($opname->items as $item) {
            $kunci = (int) $item->id_opname_item;
            $rules["qtyFisik.{$kunci}"] = ['required', 'regex:/^\d{1,9}(\.\d{1,3})?$/'];
            $messages["qtyFisik.{$kunci}.required"] = 'Qty fisik wajib diisi.';
            $messages["qtyFisik.{$kunci}.regex"] = 'Qty fisik harus angka positif, maksimal 3 desimal, gunakan titik.';
        }

        $this->validate($rules, $messages);
    }

    private function teksQty(string $qty): string
    {
        $rapi = rtrim(rtrim($qty, '0'), '.');

        return $rapi === '' || $rapi === '-' ? '0' : $rapi;
    }

    private function teksToleransi(): string
    {
        $nilai = trim((string) config('senju.opname_toleransi_persen', '2'));

        if (str_contains($nilai, '.')) {
            $nilai = rtrim(rtrim($nilai, '0'), '.');
        }

        return str_replace('.', ',', $nilai);
    }

    public function render()
    {
        $service = app(OpnameService::class);

        $detail = null;
        $preview = [];
        $statusBaris = [];

        if ($this->detailId) {
            $detail = Opname::query()
                ->with(['items.item', 'warehouse', 'user', 'approver'])
                ->find($this->detailId);

            if (! $detail) {
                $this->detailId = null;
                $this->qtyFisik = [];
            }
        }

        if ($detail) {
            foreach ($detail->items as $line) {
                $kunci = (int) $line->id_opname_item;
                $selisihTersimpan = (string) $line->selisih;
                $melebihi = $service->melebihiToleransi((string) $line->qty_sistem, $selisihTersimpan);

                $statusBaris[$kunci] = bccomp($selisihTersimpan, '0', 3) === 0
                    ? 'sesuai'
                    : ($melebihi ? 'lebih' : 'dalam');

                if ($detail->status !== StatusOpname::DRAFT) {
                    continue;
                }

                $mentah = trim((string) ($this->qtyFisik[$kunci] ?? ''));

                if (! preg_match('/^\d{1,9}(\.\d{1,3})?$/', $mentah)) {
                    $preview[$kunci] = null;

                    continue;
                }

                $fisik = bcadd($mentah, '0', 3);
                $selisih = bcsub($fisik, (string) $line->qty_sistem, 3);

                $preview[$kunci] = [
                    'fisik' => $fisik,
                    'selisih' => $selisih,
                    'nilai' => $service->estimasiNilai((int) $detail->id_warehouse, (int) $line->id_item, $selisih),
                    'melebihi' => $service->melebihiToleransi((string) $line->qty_sistem, $selisih),
                ];
            }
        }

        $opnames = Opname::query()
            ->with(['warehouse', 'user', 'approver'])
            ->withCount('items')
            ->orderByDesc('tgl')
            ->orderByDesc('id_opname')
            ->paginate(25);

        return view('livewire.stok.opname-manager', [
            'warehouseOptions' => Warehouse::query()->orderBy('nama')->get(),
            'opnames' => $opnames,
            'detail' => $detail,
            'preview' => $preview,
            'statusBaris' => $statusBaris,
            'toleransiTeks' => $this->teksToleransi(),
        ]);
    }
}
