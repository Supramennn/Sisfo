<?php

namespace App\Livewire\Penjualan;

use App\Enums\MetodeBayar;
use App\Enums\StatusSale;
use App\Livewire\Concerns\PaginasiSenju;
use App\Models\Menu;
use App\Models\Sale;
use App\Services\SalesService;
use App\Support\Desimal;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use InvalidArgumentException;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
class PenjualanManager extends Component
{
    use PaginasiSenju, WithPagination;

    public string $tgl = '';

    public string $metode_bayar = '';

    /**
     * @var array<int|string, int|string>
     */
    public array $cart = [];

    public ?int $receiptId = null;

    public function mount(): void
    {
        Gate::authorize('viewAny', Sale::class);

        $this->tgl = now()->toDateString();
        $this->metode_bayar = MetodeBayar::TUNAI->value;
    }

    public function tambahMenu(int $idMenu): void
    {
        Gate::authorize('create', Sale::class);

        $menu = Menu::query()->where('aktif', true)->whereHas('recipes')->find($idMenu);
        if (! $menu) {
            return;
        }

        $qty = (int) ($this->cart[$menu->id_menu] ?? 0);
        if ($qty >= 999) {
            return;
        }

        $this->cart[$menu->id_menu] = $qty + 1;
        $this->receiptId = null;
        $this->resetErrorBag(['penjualan', 'keranjang']);
    }

    public function kurangMenu(int $idMenu): void
    {
        Gate::authorize('create', Sale::class);

        if (! array_key_exists($idMenu, $this->cart)) {
            return;
        }

        $qty = (int) $this->cart[$idMenu] - 1;
        if ($qty <= 0) {
            unset($this->cart[$idMenu]);
        } else {
            $this->cart[$idMenu] = $qty;
        }

        $this->receiptId = null;
        $this->resetErrorBag(['penjualan', 'keranjang']);
    }

    public function hapusMenu(int $idMenu): void
    {
        Gate::authorize('create', Sale::class);

        unset($this->cart[$idMenu]);
        $this->receiptId = null;
        $this->resetErrorBag(['penjualan', 'keranjang']);
    }

    public function kosongkanKeranjang(): void
    {
        Gate::authorize('create', Sale::class);

        $this->cart = [];
        $this->receiptId = null;
        $this->resetErrorBag(['penjualan', 'keranjang']);
    }

    public function simpan(SalesService $service): void
    {
        Gate::authorize('create', Sale::class);

        $this->validate([
            'tgl' => ['required', 'date'],
            'metode_bayar' => ['required', Rule::enum(MetodeBayar::class)],
        ], [
            'tgl.required' => 'Tanggal penjualan wajib diisi.',
            'tgl.date' => 'Tanggal penjualan tidak valid.',
            'metode_bayar.required' => 'Metode bayar wajib dipilih.',
            'metode_bayar.enum' => 'Metode bayar tidak valid.',
        ]);

        if ($this->cart === []) {
            $this->addError('keranjang', 'Pilih minimal satu menu terlebih dahulu.');

            return;
        }

        $items = [];
        $adaKesalahan = false;

        foreach ($this->cart as $idMenu => $qtyMentah) {
            try {
                $qty = Desimal::normalisasi((string) $qtyMentah, 'Qty menu', 3);
                if (bccomp($qty, '0', 3) !== 1) {
                    throw new InvalidArgumentException('Qty menu harus lebih dari 0.');
                }
            } catch (InvalidArgumentException $e) {
                $this->addError('keranjang', $e->getMessage());
                $adaKesalahan = true;

                break;
            }

            $items[] = ['id_menu' => (int) $idMenu, 'qty' => $qty];
        }

        if ($adaKesalahan) {
            return;
        }

        try {
            $sale = $service->catat([
                'tgl' => $this->tgl,
                'id_user' => auth()->id(),
                'metode_bayar' => $this->metode_bayar,
                'items' => $items,
            ]);

            $this->cart = [];
            $this->receiptId = $sale->id_sale;

            $pesan = $sale->status === StatusSale::SELESAI
                ? "Penjualan {$sale->no_sale} tersimpan. Stok bahan sudah dipotong FEFO."
                : "Penjualan {$sale->no_sale} tersimpan dan menunggu persetujuan stok Inventory.";
            session()->flash('status', $pesan);
        } catch (DomainException|InvalidArgumentException $e) {
            $this->addError('penjualan', $e->getMessage());
        }
    }

    public function lihatBukti(int $id): void
    {
        $sale = Sale::query()->with(['user', 'items.menu'])->findOrFail($id);
        Gate::authorize('view', $sale);

        $this->receiptId = $sale->id_sale;
        $this->resetValidation();
    }

    public function tutupBukti(): void
    {
        $this->receiptId = null;
    }

    public function setujui(int $id, SalesService $service): void
    {
        $sale = Sale::query()->findOrFail($id);
        Gate::authorize('setujuiStok', $sale);

        try {
            $service->setujuiStok($sale, auth()->user());
            session()->flash('status', "Stok untuk penjualan {$sale->no_sale} sudah dipotong FEFO. Penjualan selesai.");
        } catch (DomainException|InvalidArgumentException $e) {
            $this->addError('approval', $e->getMessage());
        }
    }

    public function tolak(int $id, SalesService $service): void
    {
        $sale = Sale::query()->findOrFail($id);
        Gate::authorize('tolakStok', $sale);

        try {
            $service->tolakStok($sale, auth()->user());
            session()->flash('status', "Penjualan {$sale->no_sale} ditolak. Stok tidak berubah.");
        } catch (DomainException|InvalidArgumentException $e) {
            $this->addError('approval', $e->getMessage());
        }
    }

    /**
     * @return array<int, array{id_menu: int, qty: string}>
     */
    private function itemKeranjang(): array
    {
        $items = [];

        foreach ($this->cart as $idMenu => $qty) {
            if (! is_numeric($idMenu) || (int) $idMenu <= 0) {
                continue;
            }

            $items[] = ['id_menu' => (int) $idMenu, 'qty' => (string) $qty];
        }

        return $items;
    }

    public function render()
    {
        $service = app(SalesService::class);
        $bolehJual = Gate::allows('create', Sale::class);
        $itemsKeranjang = $this->itemKeranjang();

        $menus = Menu::query()
            ->where('aktif', true)
            ->whereHas('recipes')
            ->orderBy('jenis')
            ->orderBy('nama')
            ->get()
            ->groupBy(fn (Menu $menu) => $menu->jenis->value);

        $total = ['subtotal' => '0.00', 'pb1' => '0.00', 'total' => '0.00', 'baris' => []];

        if ($bolehJual && $itemsKeranjang !== []) {
            try {
                $total = $service->hitungTotal($itemsKeranjang);
            } catch (InvalidArgumentException|DomainException) {
                $total = ['subtotal' => '0.00', 'pb1' => '0.00', 'total' => '0.00', 'baris' => []];
            }
        }

        $shortages = [];
        if ($bolehJual && $itemsKeranjang !== []) {
            $pada = $this->tanggalAman($this->tgl);
            $shortages = $service->kekuranganStok($itemsKeranjang, $pada);
        }

        $receipt = null;
        if ($this->receiptId) {
            $receipt = Sale::query()->with(['user', 'items.menu'])->find($this->receiptId);
        }

        $sales = Sale::query()
            ->with(['user', 'items.menu'])
            ->orderByDesc('tgl')
            ->orderByDesc('id_sale')
            ->paginate(25);

        $pending = Sale::query()
            ->with(['user', 'items.menu'])
            ->where('status', StatusSale::MENUNGGU_STOK->value)
            ->orderBy('tgl')
            ->orderBy('id_sale')
            ->get();

        $pendingKurang = [];
        foreach ($pending as $sale) {
            $items = [];
            foreach ($sale->items as $saleItem) {
                $items[] = ['id_menu' => (int) $saleItem->id_menu, 'qty' => (string) $saleItem->qty];
            }
            $pendingKurang[$sale->id_sale] = $service->kekuranganStok(
                $items,
                CarbonImmutable::parse($sale->tgl->toDateString())->startOfDay()
            );
        }

        return view('livewire.penjualan.penjualan-manager', [
            'bolehJual' => $bolehJual,
            'menusPerJenis' => $menus,
            'total' => $total,
            'shortages' => $shortages,
            'receipt' => $receipt,
            'sales' => $sales,
            'pending' => $pending,
            'pendingKurang' => $pendingKurang,
            'metodeOptions' => MetodeBayar::cases(),
            'pb1Teks' => $this->teksPersen((string) config('senju.pb1_persen', '10')),
            'jenisLabels' => [
                'PAKET' => 'Paket Omakase',
                'ALA_CARTE' => 'A la carte',
                'MINUMAN' => 'Minuman',
            ],
        ]);
    }

    private function tanggalAman(string $tgl): CarbonImmutable
    {
        try {
            return CarbonImmutable::parse($tgl)->startOfDay();
        } catch (\Throwable) {
            return CarbonImmutable::now()->startOfDay();
        }
    }

    private function teksPersen(string $nilai): string
    {
        $rapi = str_contains($nilai, '.') ? rtrim(rtrim($nilai, '0'), '.') : $nilai;

        return str_replace('.', ',', $rapi === '' ? '0' : $rapi);
    }
}
