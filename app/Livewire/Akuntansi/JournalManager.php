<?php

namespace App\Livewire\Akuntansi;

use App\Livewire\Concerns\PaginasiSenju;
use App\Models\Account;
use App\Models\Journal;
use App\Models\Period;
use App\Services\AccountingService;
use DomainException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use InvalidArgumentException;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
class JournalManager extends Component
{
    use PaginasiSenju, WithPagination;

    public string $filterPeriode = '';

    public string $filterSumber = '';

    public ?int $detailId = null;

    public bool $formManualOpen = false;

    public string $tgl = '';

    public string $keterangan = '';

    /** @var array<int, array{id_akun: string, debit: string, kredit: string}> */
    public array $lines = [];

    public function mount(): void
    {
        Gate::authorize('viewAny', Journal::class);
    }

    public function updatedFilterPeriode(): void
    {
        $this->resetPage();
    }

    public function updatedFilterSumber(): void
    {
        $this->resetPage();
    }

    public function bukaDetail(int $id): void
    {
        $journal = Journal::query()->findOrFail($id);
        Gate::authorize('view', $journal);

        $this->detailId = $journal->id_jurnal;
        $this->resetValidation('jurnal');
    }

    public function tutupDetail(): void
    {
        $this->detailId = null;
    }

    public function bukaFormManual(): void
    {
        Gate::authorize('create', Journal::class);

        $this->resetFormManual();
        $this->tgl = now()->toDateString();
        $this->lines = [
            ['id_akun' => '', 'debit' => '', 'kredit' => ''],
            ['id_akun' => '', 'debit' => '', 'kredit' => ''],
        ];
        $this->formManualOpen = true;
    }

    public function tambahBaris(): void
    {
        if (count($this->lines) >= 20) {
            return;
        }

        $this->lines[] = ['id_akun' => '', 'debit' => '', 'kredit' => ''];
    }

    public function hapusBaris(int $index): void
    {
        if (count($this->lines) <= 2) {
            return;
        }

        unset($this->lines[$index]);
        $this->lines = array_values($this->lines);
    }

    public function batalManual(): void
    {
        $this->resetFormManual();
    }

    public function simpanManual(AccountingService $service): void
    {
        Gate::authorize('create', Journal::class);

        $this->validate([
            'tgl' => ['required', 'date'],
            'keterangan' => ['required', 'string', 'max:255'],
            'lines' => ['required', 'array', 'min:2'],
            'lines.*.id_akun' => ['required', 'integer', Rule::exists('accounts', 'id_akun')->whereNull('deleted_at')],
            'lines.*.debit' => ['nullable', 'string', 'regex:/^\d{1,16}(\.\d{1,2})?$/'],
            'lines.*.kredit' => ['nullable', 'string', 'regex:/^\d{1,16}(\.\d{1,2})?$/'],
        ], [
            'tgl.required' => 'Tanggal jurnal wajib diisi.',
            'keterangan.required' => 'Keterangan jurnal wajib diisi.',
            'lines.min' => 'Jurnal manual minimal memiliki dua baris.',
        ]);

        $lines = [];
        foreach ($this->lines as $line) {
            $debit = trim((string) ($line['debit'] ?? ''));
            $kredit = trim((string) ($line['kredit'] ?? ''));
            $lines[] = [
                'id_akun' => (int) $line['id_akun'],
                'debit' => $debit === '' ? '0' : $debit,
                'kredit' => $kredit === '' ? '0' : $kredit,
            ];
        }

        try {
            $journal = $service->catatJurnalManual([
                'tgl' => $this->tgl,
                'keterangan' => $this->keterangan,
                'lines' => $lines,
            ]);

            $this->resetFormManual();
            $this->detailId = $journal->id_jurnal;
            session()->flash('status', "Jurnal {$journal->no_jurnal} berhasil dicatat.");
        } catch (DomainException|InvalidArgumentException $e) {
            $this->addError('jurnal', $e->getMessage());
        }
    }

    public function balikJurnal(int $id, AccountingService $service): void
    {
        $journal = Journal::query()->findOrFail($id);
        Gate::authorize('reverse', $journal);

        try {
            $balik = $service->balikJurnal($journal);
            session()->flash('status', "Jurnal balik {$balik->no_jurnal} berhasil dibuat.");
        } catch (DomainException|InvalidArgumentException $e) {
            $this->addError('jurnal', $e->getMessage());
        }
    }

    private function resetFormManual(): void
    {
        $this->reset(['formManualOpen', 'tgl', 'keterangan', 'lines']);
        $this->resetValidation();
    }

    public function render()
    {
        $journals = Journal::query()
            ->with(['period', 'user', 'lines'])
            ->when($this->filterPeriode !== '', fn ($q) => $q->where('id_periode', (int) $this->filterPeriode))
            ->when($this->filterSumber !== '', fn ($q) => $q->where('sumber', $this->filterSumber))
            ->orderByDesc('tgl')
            ->orderByDesc('id_jurnal')
            ->paginate(15);

        $detail = $this->detailId
            ? Journal::query()->with(['lines.akun', 'period', 'user'])->find($this->detailId)
            : null;

        $periods = Period::query()->orderByDesc('tahun')->orderByDesc('bulan')->get();
        $accounts = Account::query()->orderBy('kode')->get();
        $reversedIds = Journal::query()
            ->where('ref_tipe', 'KOREKSI')
            ->pluck('ref_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        return view('livewire.akuntansi.journal-manager', [
            'journals' => $journals,
            'detail' => $detail,
            'periods' => $periods,
            'accounts' => $accounts,
            'reversedIds' => $reversedIds,
            'sumberOptions' => ['OTOMATIS', 'MANUAL'],
        ]);
    }
}
