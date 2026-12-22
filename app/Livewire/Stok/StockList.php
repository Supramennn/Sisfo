<?php

namespace App\Livewire\Stok;

use App\Enums\ItemKategori;
use App\Livewire\Concerns\PaginasiSenju;
use App\Models\Item;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\Warehouse;
use App\Services\InventoryService;
use App\Support\Kedaluwarsa;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
class StockList extends Component
{
    use PaginasiSenju, WithPagination;

    public string $id_warehouse = '';

    public string $kategori = '';

    public string $tab = 'stok';

    public string $id_item_kartu = '';

    public function mount(): void
    {
        Gate::authorize('viewAny', StockBalance::class);
    }

    public function updatedIdWarehouse(): void
    {
        $this->resetPage();
    }

    public function updatedKategori(): void
    {
        $this->resetPage();
    }

    public function updatedIdItemKartu(): void
    {
        $this->resetPage();
    }

    public function setTab(string $tab): void
    {
        if (! in_array($tab, ['stok', 'kartu'], true)) {
            return;
        }

        $this->tab = $tab;
        $this->resetPage();
    }

    public function resetFilter(): void
    {
        $this->reset(['id_warehouse', 'kategori']);
        $this->resetPage();
    }

    public function render()
    {
        $inventory = app(InventoryService::class);
        $idWarehouse = $this->id_warehouse !== '' ? (int) $this->id_warehouse : null;
        $kategoriEnum = ItemKategori::tryFrom($this->kategori);

        $stok = DB::table('stock_balances as sb')
            ->join('batches as b', 'b.id_batch', '=', 'sb.id_batch')
            ->join('items as i', 'i.id_item', '=', 'b.id_item')
            ->join('warehouses as w', 'w.id_warehouse', '=', 'sb.id_warehouse')
            ->where('sb.qty', '>', 0)
            ->whereNull('i.deleted_at')
            ->whereNull('w.deleted_at')
            ->when($idWarehouse, fn ($q) => $q->where('sb.id_warehouse', $idWarehouse))
            ->when($kategoriEnum, fn ($q) => $q->where('i.kategori', $kategoriEnum->value))
            ->orderBy('i.nama')
            ->orderBy('b.tgl_kedaluwarsa')
            ->orderBy('b.tgl_terima')
            ->select([
                'sb.id_warehouse', 'sb.qty', 'w.nama as warehouse',
                'b.id_batch', 'b.no_batch', 'b.tgl_kedaluwarsa',
                'i.id_item', 'i.kode', 'i.nama', 'i.kategori', 'i.satuan_beli',
                'i.satuan_pakai', 'i.stok_min',
            ])
            ->paginate(25);

        $stok->through(function ($row) {
            $status = Kedaluwarsa::status((string) $row->tgl_kedaluwarsa);
            $row->kedaluwarsa_level = $status['level'];
            $row->kedaluwarsa_label = Kedaluwarsa::label($status['level'], $status['jam']);
            $row->kedaluwarsa_badge = Kedaluwarsa::badgeClass($status['level']);

            return $row;
        });

        $kedaluwarsa = $this->tab === 'stok'
            ? $inventory->peringatanKedaluwarsa($idWarehouse, $kategoriEnum)
            : collect();
        $stokMinimum = $this->tab === 'stok'
            ? $inventory->peringatanStokMinimum($kategoriEnum, $idWarehouse)
            : collect();

        $itemKartu = null;
        $movements = null;

        if ($this->tab === 'kartu' && $this->id_item_kartu !== '') {
            $itemKartu = Item::query()->find((int) $this->id_item_kartu);

            if ($itemKartu) {
                $movements = StockMovement::query()
                    ->with(['batch', 'warehouse'])
                    ->where('id_item', $itemKartu->id_item)
                    ->when($idWarehouse, fn ($q) => $q->where('id_warehouse', $idWarehouse))
                    ->orderByDesc('tgl')
                    ->orderByDesc('id_mutasi')
                    ->paginate(25);
            }
        }

        return view('livewire.stok.stock-list', [
            'warehouseOptions' => Warehouse::query()->orderBy('nama')->get(),
            'kategoriOptions' => ItemKategori::cases(),
            'itemOptions' => Item::query()->orderBy('nama')->get(),
            'stok' => $stok,
            'kedaluwarsa' => $kedaluwarsa,
            'stokMinimum' => $stokMinimum,
            'itemKartu' => $itemKartu,
            'movements' => $movements,
        ]);
    }
}
