<?php

namespace App\Livewire;

use App\Enums\Peran;
use App\Models\Account;
use App\Models\Item;
use App\Models\Menu;
use App\Models\Period;
use App\Models\PurchaseOrder;
use App\Models\Sale;
use App\Models\StockBalance;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\InventoryService;
use App\Support\Kedaluwarsa;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
class Dashboard extends Component
{
    /**
     * @return array<int, array{label: string, nilai: int, route: string}>
     */
    public function kartu(): array
    {
        $user = auth()->user();
        $cards = [];

        if ($user->hasAnyRole([Peran::INVENTORY, Peran::PURCHASING])) {
            $cards[] = ['label' => 'Item aktif', 'nilai' => Item::query()->where('aktif', true)->count(), 'route' => 'items.index'];
        }

        if (Gate::allows('viewAny', Supplier::class)) {
            $cards[] = ['label' => 'Supplier', 'nilai' => Supplier::query()->count(), 'route' => 'suppliers.index'];
        }

        if (Gate::allows('viewAny', Warehouse::class)) {
            $cards[] = ['label' => 'Lokasi simpan', 'nilai' => Warehouse::query()->count(), 'route' => 'warehouses.index'];
        }

        if (Gate::allows('viewAny', PurchaseOrder::class)) {
            $cards[] = [
                'label' => 'PO terbuka',
                'nilai' => PurchaseOrder::query()->whereIn('status', ['DIKIRIM', 'SEBAGIAN'])->count(),
                'route' => 'pembelian.po',
            ];
        }

        if (Gate::allows('viewAny', Menu::class)) {
            $cards[] = [
                'label' => 'Menu aktif',
                'nilai' => Menu::query()->where('aktif', true)->count(),
                'route' => 'resep.index',
            ];
        }

        if (Gate::allows('viewAny', Sale::class)) {
            $cards[] = [
                'label' => 'Penjualan hari ini',
                'nilai' => Sale::query()
                    ->whereDate('tgl', now()->toDateString())
                    ->where('status', '!=', 'BATAL')
                    ->count(),
                'route' => 'penjualan.index',
            ];
        }

        if (Gate::allows('viewAny', Account::class)) {
            $cards[] = ['label' => 'Akun COA', 'nilai' => Account::query()->count(), 'route' => 'akuntansi.coa'];
            $cards[] = ['label' => 'Periode terbuka', 'nilai' => Period::query()->where('status', 'BUKA')->count(), 'route' => 'akuntansi.coa'];
        }

        if (Gate::allows('viewAny', User::class)) {
            $cards[] = ['label' => 'Pengguna aktif', 'nilai' => User::query()->where('aktif', true)->count(), 'route' => 'admin.users'];
        }

        return $cards;
    }

    public function render()
    {
        $peringatan = null;

        if (Gate::allows('viewAny', StockBalance::class)) {
            $inventory = app(InventoryService::class);
            $peringatan = [
                'kedaluwarsa' => $inventory->peringatanKedaluwarsa(),
                'stok_min' => $inventory->peringatanStokMinimum(),
            ];
        }

        return view('livewire.dashboard', [
            'cards' => $this->kartu(),
            'peringatan' => $peringatan,
            'batasJam' => Kedaluwarsa::ambangJamMaksimum(),
        ]);
    }
}
