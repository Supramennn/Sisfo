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
use App\Services\AccountingService;
use App\Services\InventoryService;
use App\Services\LaporanEksporService;
use App\Services\ReportService;
use App\Services\SalesService;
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

        $notifikasiLaporan = [];
        $ringkasanAkuntansi = null;
        if (Gate::allows('lihat-laporan')) {
            $notifikasiLaporan = array_values(array_filter(
                app(LaporanEksporService::class)->notifikasi((int) auth()->id()),
                fn (array $item) => ($item['status'] ?? null) === 'siap',
            ));

            $sekarang = now();
            $period = Period::query()
                ->where('bulan', $sekarang->month)
                ->where('tahun', $sekarang->year)
                ->first()
                ?? Period::query()->orderByDesc('tahun')->orderByDesc('bulan')->first();

            if ($period) {
                $laporan = app(ReportService::class)->labaRugi($period);
                $sales = app(SalesService::class);
                $hutang = app(AccountingService::class)->daftarHutang();
                $batasJatuhTempo = now()->addDays(7)->toDateString();
                $hutangJatuhTempo = '0.00';

                foreach ($hutang as $baris) {
                    if ($baris['jatuh_tempo'] <= $batasJatuhTempo) {
                        $hutangJatuhTempo = bcadd($hutangJatuhTempo, $baris['sisa'], 2);
                    }
                }

                $ringkasanAkuntansi = [
                    'label' => $laporan['label'],
                    'total_pendapatan' => $laporan['total_pendapatan'],
                    'total_beban' => $laporan['total_beban'],
                    'laba' => $laporan['laba'],
                    'penjualan' => $sales->totalPenjualanPeriode($period->bulan, $period->tahun),
                    'hpp' => $sales->hppPeriode($period->bulan, $period->tahun),
                    'nilai_persediaan' => app(InventoryService::class)->nilaiPersediaan(),
                    'hutang_jatuh_tempo' => $hutangJatuhTempo,
                ];
            }
        }

        return view('livewire.dashboard', [
            'cards' => $this->kartu(),
            'peringatan' => $peringatan,
            'batasJam' => Kedaluwarsa::ambangJamMaksimum(),
            'notifikasiLaporan' => $notifikasiLaporan,
            'ringkasanAkuntansi' => $ringkasanAkuntansi,
        ]);
    }
}
