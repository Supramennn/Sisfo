<?php

namespace App\Livewire\Akuntansi;

use App\Models\CashbankAccount;
use App\Models\Payment;
use App\Services\AccountingService;
use DomainException;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
class CashbankManager extends Component
{
    public bool $formBayarOpen = false;

    public string $idGr = '';

    public string $idKasbank = '';

    public string $tgl = '';

    public string $jumlah = '';

    public function mount(): void
    {
        Gate::authorize('viewAny', CashbankAccount::class);
        Gate::authorize('viewAny', Payment::class);
    }

    public function pilihPembayaran(int $idGr, AccountingService $service): void
    {
        Gate::authorize('create', Payment::class);

        $hutang = collect($service->daftarHutang())->firstWhere('id_gr', $idGr);
        if (! $hutang) {
            $this->addError('pembayaran', 'Penerimaan barang tidak ditemukan atau sudah lunas.');

            return;
        }

        $kasbank = CashbankAccount::query()->orderBy('nama')->first();

        $this->resetValidation();
        $this->idGr = (string) $idGr;
        $this->idKasbank = $kasbank ? (string) $kasbank->id_kasbank : '';
        $this->tgl = now()->toDateString();
        $this->jumlah = $hutang['sisa'];
        $this->formBayarOpen = true;
    }

    public function batalBayar(): void
    {
        $this->reset(['formBayarOpen', 'idGr', 'idKasbank', 'tgl', 'jumlah']);
        $this->resetValidation();
    }

    public function simpanPembayaran(AccountingService $service): void
    {
        Gate::authorize('create', Payment::class);

        $this->validate([
            'idGr' => ['required', 'integer', 'exists:goods_receipts,id_gr'],
            'idKasbank' => ['required', 'integer', 'exists:cashbank_accounts,id_kasbank'],
            'tgl' => ['required', 'date'],
            'jumlah' => ['required', 'string', 'regex:/^\d{1,16}(\.\d{1,2})?$/'],
        ], [
            'idGr.required' => 'Pilih penerimaan barang yang akan dibayar.',
            'idKasbank.required' => 'Pilih akun kas/bank.',
            'tgl.required' => 'Tanggal pembayaran wajib diisi.',
            'jumlah.required' => 'Jumlah pembayaran wajib diisi.',
        ]);

        try {
            $payment = $service->catatPembayaran([
                'id_gr' => (int) $this->idGr,
                'id_kasbank' => (int) $this->idKasbank,
                'tgl' => $this->tgl,
                'jumlah' => $this->jumlah,
            ]);

            $this->reset(['formBayarOpen', 'idGr', 'idKasbank', 'tgl', 'jumlah']);
            $this->resetValidation();
            session()->flash('status', "Pembayaran #{$payment->id_bayar} berhasil dicatat.");
        } catch (DomainException|InvalidArgumentException $e) {
            $this->addError('pembayaran', $e->getMessage());
        }
    }

    public function render()
    {
        $service = app(AccountingService::class);
        $hutang = $service->daftarHutang();
        $kasbank = $service->saldoKasBank();

        $totalHutang = '0.00';
        foreach ($hutang as $row) {
            $totalHutang = bcadd($totalHutang, $row['sisa'], 2);
        }

        $terlambat = count(array_filter($hutang, fn (array $row) => $row['terlambat'] > 0));
        $pilihanKasbank = CashbankAccount::query()->with('akun')->orderBy('nama')->get();
        $payments = Payment::query()
            ->with(['gr.po.supplier', 'kasbank.akun', 'user'])
            ->orderByDesc('tgl')
            ->orderByDesc('id_bayar')
            ->limit(20)
            ->get();

        return view('livewire.akuntansi.cashbank-manager', [
            'hutang' => $hutang,
            'kasbank' => $kasbank,
            'totalHutang' => $totalHutang,
            'terlambat' => $terlambat,
            'pilihanKasbank' => $pilihanKasbank,
            'payments' => $payments,
        ]);
    }
}
