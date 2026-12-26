<?php

namespace App\Services;

use App\Enums\JenisKoreksiSale;
use App\Enums\JenisMenu;
use App\Enums\MetodeBayar;
use App\Enums\Peran;
use App\Enums\StatusSale;
use App\Enums\TipeMutasi;
use App\Events\TransaksiTerposting;
use App\Models\Item;
use App\Models\Menu;
use App\Models\Recipe;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Models\User;
use App\Models\Warehouse;
use App\Notifications\NotifikasiSistem;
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
    public function __construct(
        private readonly InventoryService $inventory,
        private readonly NotifikasiService $notifikasi,
    ) {}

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
            } else {
                $this->notifikasi->kirimKePeran(
                    Peran::INVENTORY,
                    new NotifikasiSistem(
                        'persetujuan-stok-penjualan:'.$sale->id_sale,
                        'persetujuan_penjualan',
                        'Penjualan menunggu persetujuan stok',
                        "Penjualan {$sale->no_sale} menunggu persetujuan stok Inventory.",
                        route('penjualan.index', absolute: false),
                    ),
                );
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

    public function voidPenuh(Sale $sale, string $alasan, ?User $pengguna = null): SaleReturn
    {
        return $this->catatKoreksi($sale, JenisKoreksiSale::VOID, [], $alasan, $pengguna);
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     */
    public function returSebagian(Sale $sale, array $items, string $alasan, ?User $pengguna = null): SaleReturn
    {
        return $this->catatKoreksi($sale, JenisKoreksiSale::RETUR, $items, $alasan, $pengguna);
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     */
    private function catatKoreksi(Sale $sale, JenisKoreksiSale $jenis, array $items, string $alasan, ?User $pengguna): SaleReturn
    {
        return DB::transaction(function () use ($sale, $jenis, $items, $alasan, $pengguna) {
            $data = Sale::query()
                ->lockForUpdate()
                ->with(['items.menu.recipes', 'returns.items'])
                ->findOrFail($sale->id_sale);

            $actor = $this->pastikanKoreksi($pengguna, $data);

            $alasan = trim($alasan);
            if ($alasan === '') {
                throw new InvalidArgumentException('Alasan koreksi penjualan wajib diisi.');
            }
            if (mb_strlen($alasan) > 255) {
                throw new InvalidArgumentException('Alasan koreksi penjualan maksimal 255 karakter.');
            }

            if ($data->status !== StatusSale::SELESAI) {
                throw new DomainException('Hanya penjualan berstatus SELESAI yang dapat dikoreksi.');
            }

            $sudahVoid = $data->returns->contains(fn (SaleReturn $retur) => $retur->jenis === JenisKoreksiSale::VOID);
            if ($sudahVoid) {
                throw new DomainException('Penjualan sudah di-void dan tidak dapat dikoreksi lagi.');
            }

            if ($jenis === JenisKoreksiSale::VOID && $data->returns->isNotEmpty()) {
                throw new DomainException('Penjualan yang sudah memiliki retur tidak dapat di-void. Gunakan retur untuk sisa item.');
            }

            $tgl = CarbonImmutable::now()->startOfDay();
            $this->inventory->pastikanPeriodeBuka($tgl, 'Koreksi penjualan');

            $saleItems = $data->items->sortBy('id_sale_item')->keyBy('id_sale_item');
            if ($saleItems->isEmpty()) {
                throw new DomainException('Penjualan tidak memiliki item sehingga tidak dapat dikoreksi.');
            }

            $qtyLama = [];
            foreach ($saleItems as $idSaleItem => $saleItem) {
                $qtyLama[$idSaleItem] = '0.000';
                foreach ($data->returns as $retur) {
                    foreach ($retur->items as $itemRetur) {
                        if ((int) $itemRetur->id_sale_item === (int) $idSaleItem) {
                            $qtyLama[$idSaleItem] = bcadd($qtyLama[$idSaleItem], (string) $itemRetur->qty, 3);
                        }
                    }
                }
            }

            $qtyBaru = [];
            if ($jenis === JenisKoreksiSale::VOID) {
                foreach ($saleItems as $idSaleItem => $saleItem) {
                    $qtyBaru[$idSaleItem] = (string) $saleItem->qty;
                }
            } else {
                if ($items === []) {
                    throw new InvalidArgumentException('Pilih minimal satu item dengan qty retur lebih dari 0.');
                }

                foreach ($items as $line) {
                    if (! is_array($line)) {
                        throw new InvalidArgumentException('Format item retur tidak valid.');
                    }

                    $idSaleItem = (int) ($line['id_sale_item'] ?? 0);
                    if ($idSaleItem <= 0 || ! $saleItems->has($idSaleItem)) {
                        throw new InvalidArgumentException('Item penjualan yang diretur tidak ditemukan pada penjualan ini.');
                    }
                    if (isset($qtyBaru[$idSaleItem])) {
                        throw new InvalidArgumentException('Item penjualan yang sama tidak boleh diretur lebih dari sekali dalam satu dokumen.');
                    }

                    $qty = Desimal::normalisasi((string) ($line['qty'] ?? '0'), 'Qty retur', 3);
                    if (bccomp($qty, '0', 3) !== 1) {
                        throw new InvalidArgumentException('Qty retur harus lebih dari 0.');
                    }

                    $sisa = bcsub((string) $saleItems[$idSaleItem]->qty, $qtyLama[$idSaleItem], 3);
                    if (bccomp($qty, $sisa, 3) === 1) {
                        $nama = $saleItems[$idSaleItem]->menu?->nama ?? 'item';
                        throw new DomainException(
                            "Qty retur {$nama} melebihi sisa qty yang dapat diretur (".Format::qty($sisa).').'
                        );
                    }

                    $qtyBaru[$idSaleItem] = bcadd($qtyLama[$idSaleItem], $qty, 3);
                }
            }

            $ledger = $this->ledgerKonsumsiAsli($data);

            $barisRetur = [];
            $semuaBagian = [];
            $hppKategori = [];
            $subtotal = '0.00';

            foreach ($saleItems as $idSaleItem => $saleItem) {
                if (! isset($qtyBaru[$idSaleItem])) {
                    continue;
                }

                $grupItem = $ledger[$idSaleItem] ?? null;
                if ($grupItem === null) {
                    throw new DomainException('Rincian konsumsi stok asli penjualan tidak ditemukan.');
                }

                $bagian = $this->bagianReturItem($grupItem, $qtyLama[$idSaleItem], $qtyBaru[$idSaleItem]);
                $hppBaris = '0.00';

                foreach ($bagian as $potongan) {
                    $nilai = Uang::kali($potongan['qty'], $potongan['harga_satuan']);
                    $hppBaris = bcadd($hppBaris, $nilai, 2);
                    $hppKategori[$potongan['kategori']] = bcadd($hppKategori[$potongan['kategori']] ?? '0.00', $nilai, 2);
                    $semuaBagian[] = $potongan;
                }

                $qtyRetur = bcsub($qtyBaru[$idSaleItem], $qtyLama[$idSaleItem], 3);
                $harga = (string) $saleItem->harga;
                $subtotalBaris = Uang::kali($qtyRetur, $harga);
                $subtotal = bcadd($subtotal, $subtotalBaris, 2);

                $barisRetur[] = [
                    'id_sale_item' => (int) $idSaleItem,
                    'qty' => $qtyRetur,
                    'harga' => $harga,
                    'hpp' => $hppBaris,
                ];
            }

            if ($jenis === JenisKoreksiSale::VOID) {
                $subtotal = (string) $data->subtotal;
                $pb1 = (string) $data->pb1;
                $total = (string) $data->total;
            } else {
                $priorSubtotal = '0.00';
                $priorPb1 = '0.00';
                foreach ($data->returns as $retur) {
                    $priorSubtotal = bcadd($priorSubtotal, (string) $retur->subtotal, 2);
                    $priorPb1 = bcadd($priorPb1, (string) $retur->pb1, 2);
                }

                $sisaSubtotal = bcsub((string) $data->subtotal, $priorSubtotal, 2);
                $sisaPb1 = bcsub((string) $data->pb1, $priorPb1, 2);

                if (bccomp($subtotal, $sisaSubtotal, 2) === 0) {
                    $pb1 = $sisaPb1;
                } elseif (bccomp((string) $data->subtotal, '0', 2) === 1) {
                    $rasio = bcdiv((string) $data->pb1, (string) $data->subtotal, 10);
                    $pb1 = Uang::kali($subtotal, $rasio);
                    if (bccomp($pb1, $sisaPb1, 2) === 1) {
                        $pb1 = $sisaPb1;
                    }
                } else {
                    $pb1 = '0.00';
                }

                $total = bcadd($subtotal, $pb1, 2);
            }

            $hppTotal = '0.00';
            foreach ($hppKategori as $nilai) {
                $hppTotal = bcadd($hppTotal, $nilai, 2);
            }

            $tglKoreksi = $tgl->toDateString();
            $prefix = $jenis === JenisKoreksiSale::VOID ? 'VD' : 'RT';
            $retur = SaleReturn::create([
                'no_retur' => NomorDokumen::berikutnya($prefix, 'sale_returns', 'no_retur', 'tgl', $tglKoreksi),
                'tgl' => $tglKoreksi,
                'id_sale' => $data->id_sale,
                'id_user' => $actor->id_user,
                'jenis' => $jenis->value,
                'alasan' => $alasan,
                'subtotal' => $subtotal,
                'pb1' => $pb1,
                'total' => $total,
                'hpp' => $hppTotal,
            ]);

            foreach ($barisRetur as $baris) {
                $retur->items()->create($baris);
            }

            foreach ($semuaBagian as $potongan) {
                $this->inventory->tambahStok((int) $potongan['id_warehouse'], (int) $potongan['id_batch'], $potongan['qty']);
                $this->inventory->catatMutasi(
                    $tglKoreksi,
                    (int) $potongan['id_item'],
                    (int) $potongan['id_batch'],
                    (int) $potongan['id_warehouse'],
                    TipeMutasi::SALE_RETURN,
                    $potongan['qty'],
                    $this->inventory->nilaiMutasi($potongan['qty'], $potongan['harga_satuan']),
                    'SALE_RETURN',
                    (int) $retur->id_sale_return,
                );
            }

            $this->catatJurnalKoreksi($data, $retur, $subtotal, $pb1, $hppKategori, $tglKoreksi, (int) $actor->id_user);

            return $retur->fresh(['items', 'sale', 'user']);
        });
    }

    /**
     * @return array<int, array<int, array{recipe: Recipe, id_item: int, id_warehouse: int, kategori: string, lots: array<int, array{id_batch: int, qty: string, harga_satuan: string}>}>>
     */
    private function ledgerKonsumsiAsli(Sale $sale): array
    {
        $movements = DB::table('stock_movements')
            ->where('ref_tipe', 'SALE')
            ->where('ref_id', $sale->id_sale)
            ->where('tipe_mutasi', TipeMutasi::SALE->value)
            ->orderBy('id_mutasi')
            ->get()
            ->all();

        if ($movements === []) {
            throw new DomainException('Mutasi stok asli penjualan tidak ditemukan; koreksi tidak dapat memulihkan batch.');
        }

        $batchHarga = DB::table('batches')
            ->whereIn('id_batch', array_values(array_unique(array_map(fn ($m) => (int) $m->id_batch, $movements))))
            ->pluck('harga_satuan', 'id_batch');

        $resep = [];
        $idItems = [];
        foreach ($sale->items as $saleItem) {
            $menu = $saleItem->menu;
            if (! $menu) {
                throw new DomainException('Menu penjualan tidak ditemukan.');
            }

            foreach ($menu->recipes as $recipe) {
                $resep[$recipe->id_recipe] = $recipe;
                $idItems[$recipe->id_item] = true;
            }
        }

        $items = Item::withTrashed()->whereIn('id_item', array_keys($idItems))->get()->keyBy('id_item');
        foreach ($resep as $recipe) {
            $item = $items->get($recipe->id_item);
            if (! $item) {
                throw new DomainException('Bahan resep penjualan tidak ditemukan.');
            }
            $recipe->setRelation('item', $item);
        }

        $ledger = [];
        $index = 0;
        $jumlah = count($movements);

        foreach ($sale->items->sortBy('id_sale_item') as $saleItem) {
            $menu = $saleItem->menu;
            $warehouse = $this->warehouseUntukJenis($menu->jenis);
            $ledger[$saleItem->id_sale_item] = [];

            foreach ($menu->recipes->sortBy('id_recipe') as $recipe) {
                $butuh = $this->qtyBeliDariResep((string) $saleItem->qty, $recipe);
                if (bccomp($butuh, '0', 3) !== 1) {
                    continue;
                }

                $lots = [];
                $sisa = $butuh;

                while (bccomp($sisa, '0', 3) === 1) {
                    if ($index >= $jumlah) {
                        throw new DomainException('Mutasi stok asli penjualan tidak lengkap untuk koreksi.');
                    }

                    $movement = $movements[$index];
                    if ((int) $movement->id_item !== (int) $recipe->id_item
                        || (int) $movement->id_warehouse !== (int) $warehouse->id_warehouse
                        || bccomp((string) $movement->qty, '0', 3) !== -1) {
                        throw new DomainException('Mutasi stok asli penjualan tidak cocok dengan resep saat ini; koreksi tidak dapat diproses.');
                    }

                    $qty = bcadd(ltrim((string) $movement->qty, '-'), '0', 3);
                    if (bccomp($qty, $sisa, 3) === 1) {
                        throw new DomainException('Mutasi stok asli penjualan tidak cocok dengan resep saat ini; koreksi tidak dapat diproses.');
                    }

                    $harga = $batchHarga[(int) $movement->id_batch] ?? null;
                    if ($harga === null) {
                        throw new DomainException('Batch asal penjualan tidak ditemukan; koreksi tidak dapat diproses.');
                    }

                    $lots[] = [
                        'id_batch' => (int) $movement->id_batch,
                        'qty' => $qty,
                        'harga_satuan' => bcadd((string) $harga, '0', 2),
                    ];

                    $sisa = bcsub($sisa, $qty, 3);
                    $index++;
                }

                $ledger[$saleItem->id_sale_item][] = [
                    'recipe' => $recipe,
                    'id_item' => (int) $recipe->id_item,
                    'id_warehouse' => (int) $warehouse->id_warehouse,
                    'kategori' => $recipe->item->kategori->value,
                    'lots' => $lots,
                ];
            }
        }

        if ($index !== $jumlah) {
            throw new DomainException('Mutasi stok asli penjualan memiliki rincian yang tidak cocok dengan item penjualan.');
        }

        return $ledger;
    }

    /**
     * @param  array<int, array{recipe: Recipe, id_item: int, id_warehouse: int, kategori: string, lots: array<int, array{id_batch: int, qty: string, harga_satuan: string}>}>  $grupItem
     * @return array<int, array{id_item: int, id_batch: int, id_warehouse: int, kategori: string, qty: string, harga_satuan: string}>
     */
    private function bagianReturItem(array $grupItem, string $qtyLama, string $qtyBaru): array
    {
        $hasil = [];

        foreach ($grupItem as $grup) {
            $baru = $this->lotKumulatif($grup, $qtyBaru);
            $lama = $this->lotKumulatif($grup, $qtyLama);

            foreach ($baru as $urutan => $lotBaru) {
                $qtyLamaLot = '0.000';

                if (isset($lama[$urutan])) {
                    if ($lama[$urutan]['id_batch'] !== $lotBaru['id_batch']) {
                        throw new DomainException('Pemetaan batch retur tidak konsisten.');
                    }
                    $qtyLamaLot = $lama[$urutan]['qty'];
                }

                $qty = bcsub($lotBaru['qty'], $qtyLamaLot, 3);
                if (bccomp($qty, '0', 3) !== 1) {
                    continue;
                }

                $hasil[] = [
                    'id_item' => (int) $grup['id_item'],
                    'id_batch' => (int) $lotBaru['id_batch'],
                    'id_warehouse' => (int) $grup['id_warehouse'],
                    'kategori' => (string) $grup['kategori'],
                    'qty' => $qty,
                    'harga_satuan' => $lotBaru['harga_satuan'],
                ];
            }
        }

        return $hasil;
    }

    /**
     * @param  array{recipe: Recipe, lots: array<int, array{id_batch: int, qty: string, harga_satuan: string}>}  $grup
     * @return array<int, array{id_batch: int, qty: string, harga_satuan: string}>
     */
    private function lotKumulatif(array $grup, string $qtyMenu): array
    {
        $butuh = $this->qtyBeliDariResep($qtyMenu, $grup['recipe']);
        $hasil = [];

        foreach ($grup['lots'] as $lot) {
            if (bccomp($butuh, '0', 3) !== 1) {
                break;
            }

            $ambil = bccomp($lot['qty'], $butuh, 3) >= 0 ? $butuh : $lot['qty'];
            $hasil[] = [
                'id_batch' => (int) $lot['id_batch'],
                'qty' => $ambil,
                'harga_satuan' => $lot['harga_satuan'],
            ];
            $butuh = bcsub($butuh, $ambil, 3);
        }

        if (bccomp($butuh, '0', 3) === 1) {
            throw new DomainException('Qty retur melebihi konsumsi stok asli penjualan.');
        }

        return $hasil;
    }

    /**
     * @param  array<string, string>  $hppKategori
     */
    private function catatJurnalKoreksi(
        Sale $sale,
        SaleReturn $retur,
        string $subtotal,
        string $pb1,
        array $hppKategori,
        string $tgl,
        int $idUser,
    ): void {
        $konteksKas = $this->konteksKasBank($sale->metode_bayar);
        $baris = [];

        if (bccomp($subtotal, '0', 2) === 1) {
            $baris[] = [
                'event' => 'retur_penjualan_pendapatan',
                'konteks' => $konteksKas,
                'nominal' => $subtotal,
            ];
        }

        if (bccomp($pb1, '0', 2) === 1) {
            $baris[] = [
                'event' => 'retur_penjualan_pb1',
                'konteks' => $konteksKas,
                'nominal' => $pb1,
            ];
        }

        foreach ($hppKategori as $kategori => $nominal) {
            if (bccomp($nominal, '0', 2) === 1) {
                $baris[] = [
                    'event' => 'retur_hpp_penjualan',
                    'konteks' => $kategori,
                    'nominal' => $nominal,
                ];
            }
        }

        if ($baris === []) {
            return;
        }

        $label = $retur->jenis === JenisKoreksiSale::VOID ? 'Void penjualan' : 'Retur penjualan';

        TransaksiTerposting::dispatch(
            'SALE_RETURN',
            (int) $retur->id_sale_return,
            $tgl,
            $idUser,
            "{$label} {$sale->no_sale} ({$retur->no_retur}): {$retur->alasan}",
            $baris,
        );
    }

    private function pastikanKoreksi(?User $pengguna, Sale $sale): User
    {
        $user = $pengguna ?? Auth::user();
        if (! $user instanceof User) {
            throw new AuthorizationException('Pengguna koreksi penjualan tidak ditemukan.');
        }

        $boleh = $user->hasRole(Peran::MANAJER_AKUNTANSI)
            || ($user->hasRole(Peran::SALES)
                && $sale->tgl->toDateString() === CarbonImmutable::now()->toDateString());

        if (! $boleh) {
            throw new AuthorizationException('Hanya Sales untuk transaksi hari yang sama atau Manajer Accounting yang dapat mengoreksi penjualan.');
        }

        return $user;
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

        $retur = DB::table('sale_returns')
            ->whereBetween('tgl', [$awal, $akhir])
            ->pluck('hpp');

        foreach ($retur as $hpp) {
            $total = bcsub($total, (string) $hpp, 2);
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

        $retur = DB::table('sale_returns')
            ->whereBetween('tgl', [$awal, $akhir])
            ->pluck('total');

        foreach ($retur as $nilai) {
            $total = bcsub($total, (string) $nilai, 2);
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

        $retur = DB::table('sale_return_items as sri')
            ->join('sale_returns as r', 'r.id_sale_return', '=', 'sri.id_sale_return')
            ->join('sale_items as si', 'si.id_sale_item', '=', 'sri.id_sale_item')
            ->join('menus as m', 'm.id_menu', '=', 'si.id_menu')
            ->whereBetween('r.tgl', [$awal, $akhir])
            ->select(['m.id_menu', 'm.nama', 'sri.hpp'])
            ->get();

        foreach ($retur as $row) {
            $id = (int) $row->id_menu;
            $hasil[$id] ??= ['nama' => (string) $row->nama, 'hpp' => '0.00'];
            $hasil[$id]['hpp'] = bcsub($hasil[$id]['hpp'], (string) $row->hpp, 2);
        }

        return array_values(array_filter(
            $hasil,
            fn (array $baris) => bccomp($baris['hpp'], '0', 2) !== 0,
        ));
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

        foreach ($sale->items->sortBy('id_sale_item') as $saleItem) {
            /** @var Menu|null $menu */
            $menu = $saleItem->menu;

            if (! $menu) {
                throw new DomainException('Menu penjualan tidak ditemukan.');
            }

            $warehouse = $this->warehouseUntukJenis($menu->jenis);
            $hppBaris = '0.00';

            foreach ($menu->recipes->sortBy('id_recipe') as $recipe) {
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
