<?php

namespace App\Livewire\Penjualan;

use App\Enums\JenisKoreksiSale;
use App\Enums\StatusSale;
use App\Livewire\Concerns\PaginasiSenju;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Services\SalesService;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;
use Throwable;

#[Layout('layouts.app')]
class KoreksiPenjualan extends Component
{
    use PaginasiSenju, WithPagination;

    public string $dari = '';

    public string $sampai = '';

    public string $cari = '';

    public ?int $koreksiSaleId = null;

    public string $jenis = '';

    public string $alasan = '';

    /**
     * @var array<int|string, string|int|float>
     */
    public array $qtyRetur = [];

    public function mount(): void
    {
        Gate::authorize('viewAny', SaleReturn::class);

        $this->dari = CarbonImmutable::now()->startOfMonth()->toDateString();
        $this->sampai = CarbonImmutable::now()->toDateString();
    }

    public function bukaKoreksi(int $idSale): void
    {
        $sale = Sale::query()->with(['items.menu', 'returns.items'])->findOrFail($idSale);
        Gate::authorize('koreksi', $sale);

        $this->resetErrorBag();
        $this->resetValidation();

        if ($sale->status !== StatusSale::SELESAI) {
            $this->addError('koreksi', 'Hanya penjualan berstatus SELESAI yang dapat dikoreksi.');

            return;
        }

        if ($sale->returns->contains(fn (SaleReturn $retur) => $retur->jenis === JenisKoreksiSale::VOID)) {
            $this->addError('koreksi', 'Penjualan ini sudah di-void dan tidak dapat dikoreksi lagi.');

            return;
        }

        $this->koreksiSaleId = $sale->id_sale;
        $this->jenis = JenisKoreksiSale::RETUR->value;
        $this->alasan = '';
        $this->qtyRetur = [];

        foreach ($sale->items as $saleItem) {
            $this->qtyRetur[$saleItem->id_sale_item] = '0';
        }
    }

    public function tutupKoreksi(): void
    {
        $this->koreksiSaleId = null;
        $this->jenis = '';
        $this->alasan = '';
        $this->qtyRetur = [];
        $this->resetErrorBag();
        $this->resetValidation();
    }

    public function pilihJenis(string $jenis): void
    {
        if (! JenisKoreksiSale::tryFrom($jenis)) {
            $this->addError('koreksi', 'Jenis koreksi penjualan tidak valid.');

            return;
        }

        $this->jenis = $jenis;
        $this->resetErrorBag('koreksi');
    }

    public function simpanVoid(SalesService $service): void
    {
        Gate::authorize('viewAny', SaleReturn::class);

        $sale = $this->saleAktif();
        Gate::authorize('koreksi', $sale);

        $this->validate([
            'alasan' => ['required', 'string', 'max:255'],
        ], [
            'alasan.required' => 'Alasan koreksi wajib diisi.',
            'alasan.max' => 'Alasan koreksi maksimal 255 karakter.',
        ]);

        try {
            $retur = $service->voidPenuh($sale, $this->alasan, auth()->user());
            session()->flash('status', "Penjualan {$sale->no_sale} di-void dengan dokumen {$retur->no_retur}.");
            $this->tutupKoreksi();
        } catch (DomainException|InvalidArgumentException $e) {
            $this->addError('koreksi', $e->getMessage());
        }
    }

    public function simpanRetur(SalesService $service): void
    {
        Gate::authorize('viewAny', SaleReturn::class);

        $sale = $this->saleAktif();
        Gate::authorize('koreksi', $sale);

        $this->validate([
            'alasan' => ['required', 'string', 'max:255'],
        ], [
            'alasan.required' => 'Alasan koreksi wajib diisi.',
            'alasan.max' => 'Alasan koreksi maksimal 255 karakter.',
        ]);

        $items = [];
        foreach ($sale->items as $saleItem) {
            $qty = trim((string) ($this->qtyRetur[$saleItem->id_sale_item] ?? '0'));
            if ($qty === '' || preg_match('/^0+(\.0+)?$/', $qty)) {
                continue;
            }

            $items[] = [
                'id_sale_item' => $saleItem->id_sale_item,
                'qty' => $qty,
            ];
        }

        if ($items === []) {
            $this->addError('koreksi', 'Isi qty retur minimal satu item lebih dari 0.');

            return;
        }

        try {
            $retur = $service->returSebagian($sale, $items, $this->alasan, auth()->user());
            session()->flash('status', "Retur penjualan {$sale->no_sale} tersimpan dengan dokumen {$retur->no_retur}.");
            $this->tutupKoreksi();
        } catch (DomainException|InvalidArgumentException $e) {
            $this->addError('koreksi', $e->getMessage());
        }
    }

    public function render()
    {
        [$awal, $akhir] = $this->rentangTanggal();
        $cari = trim($this->cari);

        $sales = Sale::query()
            ->with(['user', 'items.menu', 'returns.items'])
            ->where('status', StatusSale::SELESAI->value)
            ->whereBetween('tgl', [$awal, $akhir])
            ->when($cari !== '', fn ($q) => $q->where('no_sale', 'like', '%'.$cari.'%'))
            ->orderByDesc('tgl')
            ->orderByDesc('id_sale')
            ->paginate(15);

        $sisaQty = [];
        $statusKoreksi = [];
        $semuaHabis = [];
        foreach ($sales as $sale) {
            $sisaQty[$sale->id_sale] = $this->sisaPerItem($sale);
            $statusKoreksi[$sale->id_sale] = $this->statusKoreksi($sale);
            $semuaHabis[$sale->id_sale] = true;
            foreach ($sisaQty[$sale->id_sale] as $qty) {
                if (bccomp($qty, '0', 3) === 1) {
                    $semuaHabis[$sale->id_sale] = false;
                    break;
                }
            }
        }

        $saleAktif = null;
        $sisaAktif = [];
        if ($this->koreksiSaleId) {
            $saleAktif = Sale::query()
                ->with(['user', 'items.menu', 'returns.items'])
                ->find($this->koreksiSaleId);
            if ($saleAktif) {
                $sisaAktif = $this->sisaPerItem($saleAktif);
            }
        }

        $riwayat = SaleReturn::query()
            ->with(['sale', 'user'])
            ->whereBetween('tgl', [$awal, $akhir])
            ->orderByDesc('tgl')
            ->orderByDesc('id_sale_return')
            ->limit(25)
            ->get();

        return view('livewire.penjualan.koreksi-penjualan', [
            'sales' => $sales,
            'sisaQty' => $sisaQty,
            'statusKoreksi' => $statusKoreksi,
            'semuaHabis' => $semuaHabis,
            'saleAktif' => $saleAktif,
            'sisaAktif' => $sisaAktif,
            'riwayat' => $riwayat,
            'jenisOptions' => JenisKoreksiSale::cases(),
        ]);
    }

    private function saleAktif(): Sale
    {
        if (! $this->koreksiSaleId) {
            throw new DomainException('Pilih penjualan yang akan dikoreksi terlebih dahulu.');
        }

        return Sale::query()
            ->with(['items.menu', 'returns.items'])
            ->findOrFail($this->koreksiSaleId);
    }

    /**
     * @return array<int, string>
     */
    private function sisaPerItem(Sale $sale): array
    {
        $terpakai = [];
        foreach ($sale->returns as $retur) {
            foreach ($retur->items as $itemRetur) {
                $id = (int) $itemRetur->id_sale_item;
                $terpakai[$id] = bcadd($terpakai[$id] ?? '0.000', (string) $itemRetur->qty, 3);
            }
        }

        $sisa = [];
        foreach ($sale->items as $saleItem) {
            $id = (int) $saleItem->id_sale_item;
            $sisa[$id] = bcsub((string) $saleItem->qty, $terpakai[$id] ?? '0.000', 3);
        }

        return $sisa;
    }

    private function statusKoreksi(Sale $sale): string
    {
        if ($sale->returns->contains(fn (SaleReturn $retur) => $retur->jenis === JenisKoreksiSale::VOID)) {
            return 'VOID';
        }

        if ($sale->returns->isNotEmpty()) {
            return 'DIRETUR';
        }

        return 'NORMAL';
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function rentangTanggal(): array
    {
        try {
            $dari = CarbonImmutable::parse($this->dari)->startOfDay();
        } catch (Throwable) {
            $dari = CarbonImmutable::now()->startOfMonth();
        }

        try {
            $sampai = CarbonImmutable::parse($this->sampai)->startOfDay();
        } catch (Throwable) {
            $sampai = CarbonImmutable::now()->startOfDay();
        }

        if ($dari->greaterThan($sampai)) {
            [$dari, $sampai] = [$sampai, $dari];
        }

        return [$dari->toDateString(), $sampai->toDateString()];
    }
}
