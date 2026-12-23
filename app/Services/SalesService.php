<?php

namespace App\Services;

use App\Enums\JenisMenu;
use App\Enums\MetodeBayar;
use App\Enums\Peran;
use App\Enums\StatusSale;
use App\Enums\TipeMutasi;
use App\Events\TransaksiTerposting;
use App\Models\Menu;
use App\Models\Recipe;
use App\Models\Sale;
use App\Models\User;
use App\Models\Warehouse;
use App\Support\Desimal;
use App\Support\Format;
use App\Support\NomorDokumen;
use App\Support\Uang;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class SalesService
{
    public function __construct(private readonly InventoryService $inventory) {}

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @return array{baris: array<int, array<string, mixed>>, subtotal: string, pb1: string, total: string}
     */
    public function hitungTotal(array $items): array
    {
        return $this->siapkanBaris($items);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function catat(array $data): Sale
    {
        return DB::transaction(function () use ($data) {
            try {
                $tgl = CarbonImmutable::parse((string) ($data['tgl'] ?? ''));
            } catch (\Throwable) {
                throw new InvalidArgumentException('Tanggal penjualan tidak valid.');
            }

            $this->inventory->pastikanPeriodeBuka($tgl, 'Penjualan');

            $idUser = (int) ($data['id_user'] ?? Auth::id());
            if ($idUser <= 0 || ! User::query()->whereKey($idUser)->exists()) {
                throw new InvalidArgumentException('Pengguna pencatat penjualan tidak ditemukan.');
            }

            $metode = $data['metode_bayar'] ?? null;
            if (! $metode instanceof MetodeBayar) {
                $metode = MetodeBayar::tryFrom((string) $metode);
            }
            if (! $metode) {
                throw new InvalidArgumentException('Metode bayar tidak valid.');
            }

            $items = $data['items'] ?? [];
            if (! is_array($items) || $items === []) {
                throw new InvalidArgumentException('Keranjang penjualan masih kosong.');
            }

            $total = $this->siapkanBaris($items);
            $pada = $tgl->startOfDay();
            $kebutuhan = $this->kebutuhanMentah($total['baris']);
            $kurang = $this->kurangDariKebutuhan($kebutuhan, $pada, true);
            $cukup = $kurang === [];

            $sale = Sale::create([
                'no_sale' => NomorDokumen::berikutnya('SL', 'sales', 'no_sale', 'tgl', $tgl->toDateString()),
                'tgl' => $tgl->toDateString(),
                'id_user' => $idUser,
                'subtotal' => $total['subtotal'],
                'pb1' => $total['pb1'],
                'total' => $total['total'],
                'metode_bayar' => $metode->value,
                'status' => ($cukup ? StatusSale::SELESAI : StatusSale::MENUNGGU_STOK)->value,
            ]);

            foreach ($total['baris'] as $baris) {
                $sale->items()->create([
                    'id_menu' => $baris['menu']->id_menu,
                    'qty' => $baris['qty'],
                    'harga' => $baris['harga'],
                    'hpp' => '0.00',
                ]);
            }

            if ($cukup) {
                $sale->load('items.menu.recipes.item');
                $hppPerKategori = $this->postingStok($sale, $pada);
                $this->catatJurnalPenjualan($sale, $hppPerKategori);
            }

            return $sale->fresh(['user', 'items.menu']);
        });
    }

    public function setujuiStok(Sale $sale, ?User $approver = null): Sale
    {
        $this->pastikanInventory($approver);

        return DB::transaction(function () use ($sale) {
            $data = Sale::query()
                ->lockForUpdate()
                ->with(['items.menu.recipes.item'])
                ->findOrFail($sale->id_sale);

            if ($data->status !== StatusSale::MENUNGGU_STOK) {
                throw new DomainException('Hanya penjualan yang menunggu stok yang dapat disetujui.');
            }

            $pada = CarbonImmutable::parse($data->tgl->toDateString())->startOfDay();
            $this->inventory->pastikanPeriodeBuka($pada, 'Penjualan');

            $items = [];
            foreach ($data->items as $saleItem) {
                $items[] = [
                    'id_menu' => (int) $saleItem->id_menu,
                    'qty' => (string) $saleItem->qty,
                ];
            }

            $total = $this->siapkanBaris($items);
            $kebutuhan = $this->kebutuhanMentah($total['baris']);
            $kurang = $this->kurangDariKebutuhan($kebutuhan, $pada, true);

            if ($kurang !== []) {
                $baris = $kurang[0];

                throw new DomainException(
                    "Stok {$baris['nama']} di {$baris['warehouse']} belum cukup. Butuh "
                    .Format::qty($baris['butuh'], $baris['satuan_beli']).', tersedia '
                    .Format::qty($baris['tersedia'], $baris['satuan_beli']).'.'
                );
            }

            // Muat ulang relasi agar qty dan resep yang diposting sama dengan hasil pengecekan.
            $data->load('items.menu.recipes.item');
            $hppPerKategori = $this->postingStok($data, $pada);
            $data->update(['status' => StatusSale::SELESAI->value]);
            $this->catatJurnalPenjualan($data, $hppPerKategori);

            return $data->fresh(['user', 'items.menu']);
        });
    }

    public function tolakStok(Sale $sale, ?User $approver = null): Sale
    {
        $this->pastikanInventory($approver);

        return DB::transaction(function () use ($sale) {
            $data = Sale::query()->lockForUpdate()->findOrFail($sale->id_sale);

            if ($data->status !== StatusSale::MENUNGGU_STOK) {
                throw new DomainException('Hanya penjualan yang menunggu stok yang dapat ditolak.');
            }

            $data->update(['status' => StatusSale::BATAL->value]);

            return $data->fresh(['user', 'items.menu']);
        });
    }

    /**
     * Daftar kekurangan bahan untuk banner layar penjualan.
     *
     * @param  array<int, array<string, mixed>>  $items
     * @return array<int, array<string, mixed>>
     */
    public function kekuranganStok(array $items, ?CarbonImmutable $pada = null): array
    {
        if ($items === []) {
            return [];
        }

        try {
            $total = $this->siapkanBaris($items);
        } catch (InvalidArgumentException|DomainException) {
            return [];
        }

        $pada ??= CarbonImmutable::now()->startOfDay();
        $kebutuhan = $this->kebutuhanMentah($total['baris']);

        return $this->kurangDariKebutuhan($kebutuhan, $pada, false);
    }

    public function hppPeriode(int $bulan, int $tahun): string
    {
        $awal = sprintf('%04d-%02d-01', $tahun, $bulan);
        $akhir = CarbonImmutable::parse($awal)->endOfMonth()->toDateString();

        $rows = DB::table('sale_items as si')
            ->join('sales as s', 's.id_sale', '=', 'si.id_sale')
            ->whereBetween('s.tgl', [$awal, $akhir])
            ->where('s.status', StatusSale::SELESAI->value)
            ->pluck('si.hpp');

        $total = '0.00';
        foreach ($rows as $hpp) {
            $total = bcadd($total, (string) $hpp, 2);
        }

        return $total;
    }

    public function totalPenjualanPeriode(int $bulan, int $tahun): string
    {
        $awal = sprintf('%04d-%02d-01', $tahun, $bulan);
        $akhir = CarbonImmutable::parse($awal)->endOfMonth()->toDateString();

        $rows = DB::table('sales')
            ->whereBetween('tgl', [$awal, $akhir])
            ->where('status', StatusSale::SELESAI->value)
            ->pluck('total');

        $total = '0.00';
        foreach ($rows as $nilai) {
            $total = bcadd($total, (string) $nilai, 2);
        }

        return $total;
    }

    /**
     * @return array<int, array{nama: string, hpp: string}>
     */
    public function hppPerMenu(string $awal, string $akhir): array
    {
        $rows = DB::table('sale_items as si')
            ->join('sales as s', 's.id_sale', '=', 'si.id_sale')
            ->join('menus as m', 'm.id_menu', '=', 'si.id_menu')
            ->whereBetween('s.tgl', [$awal, $akhir])
            ->where('s.status', StatusSale::SELESAI->value)
            ->select(['m.id_menu', 'm.nama', 'si.hpp'])
            ->get();

        $hasil = [];
        foreach ($rows as $row) {
            $id = (int) $row->id_menu;
            $hasil[$id] ??= ['nama' => (string) $row->nama, 'hpp' => '0.00'];
            $hasil[$id]['hpp'] = bcadd($hasil[$id]['hpp'], (string) $row->hpp, 2);
        }

        return array_values($hasil);
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @return array{baris: array<int, array<string, mixed>>, subtotal: string, pb1: string, total: string}
     */
    private function siapkanBaris(array $items): array
    {
        if ($items === []) {
            throw new InvalidArgumentException('Keranjang penjualan masih kosong.');
        }

        $idMenus = [];
        foreach ($items as $line) {
            $id = (int) ($line['id_menu'] ?? 0);
            if ($id <= 0) {
                throw new InvalidArgumentException('Menu penjualan tidak ditemukan.');
            }
            if (isset($idMenus[$id])) {
                throw new InvalidArgumentException('Menu yang sama tidak boleh muncul lebih dari sekali dalam satu penjualan.');
            }
            $idMenus[$id] = true;
        }

        $menus = Menu::query()->with('recipes.item')->whereIn('id_menu', array_keys($idMenus))->get()->keyBy('id_menu');
        $baris = [];
        $subtotal = '0.00';

        foreach ($items as $line) {
            $id = (int) $line['id_menu'];
            $menu = $menus->get($id);

            if (! $menu) {
                throw new InvalidArgumentException('Menu penjualan tidak ditemukan.');
            }

            if (! $menu->aktif) {
                throw new InvalidArgumentException("Menu {$menu->nama} sudah tidak aktif.");
            }

            if ($menu->recipes->isEmpty()) {
                throw new InvalidArgumentException("Menu {$menu->nama} belum memiliki resep.");
            }

            $qty = Desimal::normalisasi($line['qty'] ?? '0', 'Qty menu', 3);
            if (bccomp($qty, '0', 3) !== 1) {
                throw new InvalidArgumentException('Qty menu harus lebih dari 0.');
            }

            $harga = Uang::normalisasi((string) $menu->harga_jual, 2);
            $subtotalBaris = Uang::kali($qty, $harga);
            $subtotal = bcadd($subtotal, $subtotalBaris, 2);

            $baris[] = [
                'menu' => $menu,
                'qty' => $qty,
                'harga' => $harga,
                'subtotal' => $subtotalBaris,
            ];
        }

        $pb1 = Uang::kali($subtotal, bcdiv($this->pb1Persen(), '100', 6));
        $total = bcadd($subtotal, $pb1, 2);

        return [
            'baris' => $baris,
            'subtotal' => $subtotal,
            'pb1' => $pb1,
            'total' => $total,
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $barisMenu
     * @return array<int, array<string, mixed>>
     */
    private function kebutuhanMentah(array $barisMenu): array
    {
        $kebutuhan = [];

        foreach ($barisMenu as $baris) {
            /** @var Menu $menu */
            $menu = $baris['menu'];
            $warehouse = $this->warehouseUntukJenis($menu->jenis);

            foreach ($menu->recipes as $recipe) {
                if (! $recipe->item) {
                    throw new DomainException("Bahan resep menu {$menu->nama} tidak ditemukan atau sudah dihapus.");
                }

                $qtyBeli = $this->qtyBeliDariResep($baris['qty'], $recipe);

                if (bccomp($qtyBeli, '0', 3) !== 1) {
                    continue;
                }

                $kunci = $warehouse->id_warehouse.'-'.$recipe->id_item;
                if (! isset($kebutuhan[$kunci])) {
                    $kebutuhan[$kunci] = [
                        'id_warehouse' => (int) $warehouse->id_warehouse,
                        'warehouse' => (string) $warehouse->nama,
                        'id_item' => (int) $recipe->id_item,
                        'nama' => (string) $recipe->item->nama,
                        'kode' => (string) $recipe->item->kode,
                        'satuan_beli' => (string) $recipe->item->satuan_beli,
                        'butuh' => '0.000',
                    ];
                }

                $kebutuhan[$kunci]['butuh'] = bcadd($kebutuhan[$kunci]['butuh'], $qtyBeli, 3);
            }
        }

        return $kebutuhan;
    }

    /**
     * @param  array<int, array<string, mixed>>  $kebutuhan
     * @return array<int, array<string, mixed>>
     */
    private function kurangDariKebutuhan(array $kebutuhan, CarbonImmutable $pada, bool $kunci): array
    {
        $kurang = [];

        foreach ($kebutuhan as $baris) {
            $alokasi = $this->inventory->alokasiFefo(
                (int) $baris['id_warehouse'],
                (int) $baris['id_item'],
                (string) $baris['butuh'],
                $pada,
                $kunci,
                false,
                false,
            );

            $tersedia = '0.000';
            foreach ($alokasi as $bagian) {
                $tersedia = bcadd($tersedia, (string) $bagian['qty'], 3);
            }

            if (bccomp($tersedia, (string) $baris['butuh'], 3) === -1) {
                $kurang[] = array_merge($baris, [
                    'tersedia' => $tersedia,
                    'selisih' => bcsub((string) $baris['butuh'], $tersedia, 3),
                ]);
            }
        }

        return $kurang;
    }

    /**
     * @return array<string, string> total HPP per kategori item untuk jurnal persediaan
     */
    private function postingStok(Sale $sale, CarbonImmutable $pada): array
    {
        $tanggal = $pada->toDateString();
        $hppPerKategori = [];

        foreach ($sale->items as $saleItem) {
            /** @var Menu|null $menu */
            $menu = $saleItem->menu;

            if (! $menu) {
                throw new DomainException('Menu penjualan tidak ditemukan.');
            }

            $warehouse = $this->warehouseUntukJenis($menu->jenis);
            $hppBaris = '0.00';

            foreach ($menu->recipes as $recipe) {
                if (! $recipe->item) {
                    throw new DomainException("Bahan resep menu {$menu->nama} tidak ditemukan atau sudah dihapus.");
                }

                $qtyBeli = $this->qtyBeliDariResep((string) $saleItem->qty, $recipe);

                if (bccomp($qtyBeli, '0', 3) !== 1) {
                    continue;
                }

                $alokasi = $this->inventory->alokasiFefo(
                    (int) $warehouse->id_warehouse,
                    (int) $recipe->id_item,
                    $qtyBeli,
                    $pada,
                    true,
                );

                $kategori = $recipe->item->kategori->value;

                foreach ($alokasi as $bagian) {
                    $qty = (string) $bagian['qty'];
                    $hargaSatuan = (string) $bagian['harga_satuan'];

                    $this->inventory->kurangiStok((int) $warehouse->id_warehouse, (int) $bagian['id_batch'], $qty);
                    $this->inventory->catatMutasi(
                        $tanggal,
                        (int) $recipe->id_item,
                        (int) $bagian['id_batch'],
                        (int) $warehouse->id_warehouse,
                        TipeMutasi::SALE,
                        '-'.$qty,
                        $this->inventory->nilaiMutasi('-'.$qty, $hargaSatuan),
                        'SALE',
                        $sale->id_sale,
                    );

                    $nilaiBagian = Uang::kali($qty, $hargaSatuan);
                    $hppBaris = bcadd($hppBaris, $nilaiBagian, 2);
                    $hppPerKategori[$kategori] = bcadd($hppPerKategori[$kategori] ?? '0.00', $nilaiBagian, 2);
                }
            }

            $saleItem->update(['hpp' => $hppBaris]);
        }

        return $hppPerKategori;
    }

    /**
     * @param  array<string, string>  $hppPerKategori
     */
    private function catatJurnalPenjualan(Sale $sale, array $hppPerKategori): void
    {
        $konteksKas = $this->konteksKasBank($sale->metode_bayar);
        $baris = [];

        if (bccomp((string) $sale->subtotal, '0', 2) === 1) {
            $baris[] = [
                'event' => 'penjualan_pendapatan',
                'konteks' => $konteksKas,
                'nominal' => (string) $sale->subtotal,
            ];
        }

        if (bccomp((string) $sale->pb1, '0', 2) === 1) {
            $baris[] = [
                'event' => 'penjualan_pb1',
                'konteks' => $konteksKas,
                'nominal' => (string) $sale->pb1,
            ];
        }

        foreach ($hppPerKategori as $kategori => $nominal) {
            if (bccomp($nominal, '0', 2) === 1) {
                $baris[] = [
                    'event' => 'hpp_penjualan',
                    'konteks' => $kategori,
                    'nominal' => $nominal,
                ];
            }
        }

        if ($baris === []) {
            return;
        }

        TransaksiTerposting::dispatch(
            'SALE',
            (int) $sale->id_sale,
            $sale->tgl->toDateString(),
            (int) $sale->id_user,
            "Penjualan {$sale->no_sale}",
            $baris,
        );
    }

    private function konteksKasBank(MetodeBayar $metode): string
    {
        $konteks = (string) config('senju.kasbank_metode_bayar.'.$metode->value, $metode === MetodeBayar::TUNAI ? 'KAS' : 'BANK');

        if (! in_array($konteks, ['KAS', 'BANK'], true)) {
            throw new DomainException("Konfigurasi akun kas/bank untuk metode {$metode->label()} tidak valid.");
        }

        return $konteks;
    }

    private function qtyBeliDariResep(string $qtyMenu, Recipe $recipe): string
    {
        $yield = (string) $recipe->yield_persen;
        $konversi = (string) $recipe->item->konversi;

        if (bccomp($yield, '0', 2) !== 1) {
            throw new DomainException('Yield resep harus lebih dari 0.');
        }

        if (bccomp($konversi, '0', 3) !== 1) {
            throw new DomainException('Konversi satuan item harus lebih dari 0.');
        }

        $qtyPakai = bcmul($qtyMenu, (string) $recipe->qty_bersih, 6);
        $bahanKotor = bcdiv(bcmul($qtyPakai, '100', 8), $yield, 8);
        $qtyBeliMentah = bcdiv($bahanKotor, $konversi, 8);

        return $this->bulatTiga($qtyBeliMentah);
    }

    private function bulatTiga(string $nilai): string
    {
        if (bccomp($nilai, '0', 8) !== 1) {
            return '0.000';
        }

        $hasil = bcadd($nilai, '0.0005', 3);

        if (bccomp($hasil, '0', 3) !== 1) {
            return '0.001';
        }

        return $hasil;
    }

    private function warehouseUntukJenis(JenisMenu $jenis): Warehouse
    {
        $tipe = (string) config('senju.warehouse_penjualan.'.$jenis->value, $jenis->value === 'MINUMAN' ? 'BAR' : 'KITCHEN');
        $warehouse = Warehouse::query()->where('tipe', $tipe)->orderBy('id_warehouse')->first();

        if (! $warehouse) {
            throw new DomainException("Lokasi simpan tipe {$tipe} untuk penjualan {$jenis->label()} belum tersedia.");
        }

        return $warehouse;
    }

    private function pastikanInventory(?User $approver): User
    {
        $pengguna = $approver ?? Auth::user();

        if (! $pengguna instanceof User || ! $pengguna->hasRole(Peran::INVENTORY)) {
            throw new AuthorizationException('Hanya Inventory yang dapat menyetujui atau menolak kekurangan stok penjualan.');
        }

        return $pengguna;
    }

    private function pb1Persen(): string
    {
        $nilai = trim((string) config('senju.pb1_persen', '10'));

        if (! preg_match('/^\d+(\.\d+)?$/', $nilai)) {
            return '10.0000';
        }

        return bcadd($nilai, '0', 4);
    }
}
