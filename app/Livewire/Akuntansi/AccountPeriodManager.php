<?php

namespace App\Livewire\Akuntansi;

use App\Enums\AkunTipe;
use App\Enums\PeriodeStatus;
use App\Enums\SaldoNormal;
use App\Livewire\Concerns\PaginasiSenju;
use App\Models\Account;
use App\Models\Period;
use App\Services\AccountingService;
use App\Services\MasterDataService;
use DomainException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
class AccountPeriodManager extends Component
{
    use PaginasiSenju, WithPagination;

    public string $searchAkun = '';

    public bool $formAkunOpen = false;

    public ?int $editingAkunId = null;

    public string $kode = '';

    public string $nama = '';

    public string $tipe = '';

    public string $saldo_normal = '';

    public string $bulan = '';

    public string $tahun = '';

    public function mount(): void
    {
        Gate::authorize('viewAny', Account::class);
        Gate::authorize('viewAny', Period::class);
    }

    public function updatedSearchAkun(): void
    {
        $this->resetPage();
    }

    public function bukaFormAkun(): void
    {
        Gate::authorize('create', Account::class);
        $this->resetAkunForm();
        $this->formAkunOpen = true;
    }

    public function editAkun(int $id): void
    {
        $account = Account::query()->findOrFail($id);
        Gate::authorize('update', $account);

        $this->editingAkunId = $account->id_akun;
        $this->kode = $account->kode;
        $this->nama = $account->nama;
        $this->tipe = $account->tipe->value;
        $this->saldo_normal = $account->saldo_normal->value;
        $this->formAkunOpen = true;
    }

    public function simpanAkun(MasterDataService $service): void
    {
        $account = $this->editingAkunId ? Account::query()->findOrFail($this->editingAkunId) : null;
        Gate::authorize($account ? 'update' : 'create', $account ?? Account::class);

        $this->validate([
            'kode' => ['required', 'string', 'max:20', Rule::unique('accounts', 'kode')->ignore($this->editingAkunId, 'id_akun')],
            'nama' => ['required', 'string', 'max:120'],
            'tipe' => ['required', new Enum(AkunTipe::class)],
            'saldo_normal' => ['required', new Enum(SaldoNormal::class)],
        ]);

        $service->simpanAkun([
            'kode' => $this->kode,
            'nama' => $this->nama,
            'tipe' => $this->tipe,
            'saldo_normal' => $this->saldo_normal,
        ], $account);

        session()->flash('status', $account ? 'Akun berhasil diperbarui.' : 'Akun berhasil ditambahkan.');
        $this->resetAkunForm();
    }

    public function hapusAkun(int $id, MasterDataService $service): void
    {
        $account = Account::query()->findOrFail($id);
        Gate::authorize('delete', $account);

        try {
            $service->hapusAkun($account);
            session()->flash('status', 'Akun dihapus.');
        } catch (DomainException $e) {
            $this->addError('akun', $e->getMessage());
        }
    }

    public function batalAkun(): void
    {
        $this->resetAkunForm();
    }

    public function buatPeriode(AccountingService $service): void
    {
        Gate::authorize('create', Period::class);

        $this->validate([
            'bulan' => ['required', 'integer', 'min:1', 'max:12'],
            'tahun' => ['required', 'integer', 'min:2000', 'max:2100'],
        ]);

        try {
            $service->buatPeriode((int) $this->bulan, (int) $this->tahun);
            $this->reset(['bulan', 'tahun']);
            $this->resetValidation();
            session()->flash('status', 'Periode berhasil dibuat.');
        } catch (DomainException $e) {
            $this->addError('bulan', $e->getMessage());
        }
    }

    public function ubahStatusPeriode(int $id, AccountingService $service): void
    {
        $period = Period::query()->findOrFail($id);
        Gate::authorize('update', $period);

        $tujuan = $period->status === PeriodeStatus::BUKA ? PeriodeStatus::TUTUP : PeriodeStatus::BUKA;
        $service->ubahStatusPeriode($period, $tujuan);
        session()->flash('status', $tujuan === PeriodeStatus::TUTUP ? 'Periode ditutup.' : 'Periode dibuka kembali.');
    }

    private function resetAkunForm(): void
    {
        $this->reset(['editingAkunId', 'kode', 'nama', 'tipe', 'saldo_normal', 'formAkunOpen']);
        $this->resetValidation();
    }

    public function render()
    {
        $accounts = Account::query()
            ->when($this->searchAkun !== '', fn ($q) => $q->where(function ($sub) {
                $sub->where('kode', 'like', '%'.$this->searchAkun.'%')
                    ->orWhere('nama', 'like', '%'.$this->searchAkun.'%');
            }))
            ->orderBy('kode')
            ->paginate(25);

        $periods = Period::query()->orderByDesc('tahun')->orderByDesc('bulan')->get();

        return view('livewire.akuntansi.account-period-manager', [
            'accounts' => $accounts,
            'periods' => $periods,
            'tipeOptions' => AkunTipe::cases(),
            'saldoOptions' => SaldoNormal::cases(),
        ]);
    }
}
