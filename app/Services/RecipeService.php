<?php

namespace App\Services;

use App\Enums\JenisMenu;
use App\Models\Item;
use App\Models\Menu;
use App\Support\Desimal;
use App\Support\Uang;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class RecipeService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function simpanMenu(array $data, ?Menu $menu = null): Menu
    {
        $nama = trim((string) ($data['nama'] ?? ''));
        if ($nama === '' || mb_strlen($nama) > 120) {
            throw new InvalidArgumentException('Nama menu wajib diisi, maksimal 120 karakter.');
        }

        $jenis = $data['jenis'] ?? null;
        if (! $jenis instanceof JenisMenu) {
            $jenis = JenisMenu::tryFrom((string) $jenis);
        }
        if (! $jenis) {
            throw new InvalidArgumentException('Jenis menu tidak valid.');
        }

        $harga = Desimal::normalisasi($data['harga_jual'] ?? '0', 'Harga jual', 2);
        if (bccomp($harga, '0', 2) !== 1) {
            throw new InvalidArgumentException('Harga jual harus lebih dari 0.');
        }

        $atribut = [
            'nama' => $nama,
            'jenis' => $jenis->value,
            'harga_jual' => $harga,
            'aktif' => (bool) ($data['aktif'] ?? true),
        ];

        return DB::transaction(function () use ($menu, $atribut) {
            if ($menu) {
                $data = Menu::query()->lockForUpdate()->findOrFail($menu->id_menu);
                $data->update($atribut);

                return $data->fresh();
            }

            return Menu::create($atribut);
        });
    }

    /**
     * @param  array<int, array<string, mixed>>  $lines
     */
    public function simpanResep(Menu $menu, array $lines): Menu
    {
        if ($lines === []) {
            throw new InvalidArgumentException('Resep minimal berisi satu bahan.');
        }

        $baris = [];
        $idItemTerpakai = [];

        foreach ($lines as $line) {
            $idItem = (int) ($line['id_item'] ?? 0);
            $item = Item::query()->where('aktif', true)->find($idItem);

            if (! $item) {
                throw new InvalidArgumentException('Bahan resep tidak ditemukan atau sudah tidak aktif.');
            }

            if (isset($idItemTerpakai[$idItem])) {
                throw new InvalidArgumentException('Bahan yang sama tidak boleh muncul lebih dari sekali dalam resep.');
            }
            $idItemTerpakai[$idItem] = true;

            $qtyBersih = Desimal::normalisasi($line['qty_bersih'] ?? '0', 'Qty bersih', 3);
            if (bccomp($qtyBersih, '0', 3) !== 1) {
                throw new InvalidArgumentException('Qty bersih harus lebih dari 0.');
            }

            $yield = Desimal::normalisasi($line['yield_persen'] ?? '100', 'Yield', 2);
            if (bccomp($yield, '0', 2) !== 1 || bccomp($yield, '100', 2) === 1) {
                throw new InvalidArgumentException('Yield harus lebih dari 0 dan maksimal 100%.');
            }

            $baris[] = [
                'id_item' => $idItem,
                'qty_bersih' => $qtyBersih,
                'yield_persen' => $yield,
            ];
        }

        return DB::transaction(function () use ($menu, $baris) {
            $data = Menu::query()->lockForUpdate()->findOrFail($menu->id_menu);

            // Hapus satu per satu agar audit observer mencatat perubahan baris resep.
            $data->load('recipes');
            foreach ($data->recipes as $recipe) {
                $recipe->delete();
            }

            foreach ($baris as $line) {
                $data->recipes()->create($line);
            }

            return $data->fresh(['recipes.item']);
        });
    }

    /**
     * Harga standar per satuan pakai: rata-rata tertimbang batch aktif (BR-06),
     * fallback ke harga beli terakhir bila belum ada batch aktif.
     *
     * @return array{harga_beli: string, harga_pakai: string, sumber: string}
     */
    public function hargaStandar(Item $item): array
    {
        $hariIni = CarbonImmutable::now()->toDateString();

        $rows = DB::table('stock_balances as sb')
            ->join('batches as b', 'b.id_batch', '=', 'sb.id_batch')
            ->where('b.id_item', $item->id_item)
            ->where('sb.qty', '>', 0)
            ->where('b.tgl_kedaluwarsa', '>=', $hariIni)
            ->select(['sb.qty', 'b.harga_satuan'])
            ->get();

        $totalQty = '0.000';
        $totalNilai = '0.000000';
        $sumber = 'batch';

        foreach ($rows as $row) {
            $qty = bcadd((string) $row->qty, '0', 3);
            $totalQty = bcadd($totalQty, $qty, 3);
            $totalNilai = bcadd($totalNilai, bcmul($qty, (string) $row->harga_satuan, 6), 6);
        }

        if (bccomp($totalQty, '0', 3) === 1) {
            $hargaBeli = bcdiv($totalNilai, $totalQty, 6);
        } else {
            $hargaBeli = bcadd((string) $item->harga_beli_terakhir, '0', 2);
            $sumber = 'terakhir';
        }

        $konversi = (string) $item->konversi;
        if (bccomp($konversi, '0', 3) !== 1) {
            $konversi = '1.000';
        }

        return [
            'harga_beli' => bcadd($hargaBeli, '0', 6),
            'harga_pakai' => bcdiv($hargaBeli, $konversi, 8),
            'sumber' => $sumber,
        ];
    }

    /**
     * @return array{
     *     bahan_kotor: string, bahan_kotor_tampil: string, harga_satuan_pakai: string,
     *     biaya: string, satuan_pakai: string, qty_bersih: string, yield_persen: string
     * }
     */
    public function biayaBahan(Item $item, string $qtyBersih, string $yieldPersen): array
    {
        $qty = Desimal::normalisasi($qtyBersih, 'Qty bersih', 3);
        $yield = Desimal::normalisasi($yieldPersen, 'Yield', 2);

        if (bccomp($qty, '0', 3) !== 1) {
            throw new InvalidArgumentException('Qty bersih harus lebih dari 0.');
        }

        if (bccomp($yield, '0', 2) !== 1 || bccomp($yield, '100', 2) === 1) {
            throw new InvalidArgumentException('Yield harus lebih dari 0 dan maksimal 100%.');
        }

        $hargaPakai = $this->hargaStandar($item)['harga_pakai'];
        // Bahan kotor = qty bersih x 100 / yield (BR-02).
        $bahanKotor = bcdiv(bcmul($qty, '100', 8), $yield, 6);
        $biaya = Uang::kali($bahanKotor, $hargaPakai);

        return [
            'qty_bersih' => $qty,
            'yield_persen' => $yield,
            'bahan_kotor' => $bahanKotor,
            // Tampilan qty maksimal 3 desimal (DESIGN A7), perhitungan tetap memakai presisi penuh.
            'bahan_kotor_tampil' => bcadd($bahanKotor, '0.0005', 3),
            'harga_satuan_pakai' => $hargaPakai,
            'biaya' => $biaya,
            'satuan_pakai' => (string) $item->satuan_pakai,
        ];
    }

    /**
     * @return array{baris: array<int, array<string, mixed>>, total_hpp: string}
     */
    public function rincianMenu(Menu $menu): array
    {
        $menu->loadMissing('recipes.item');
        $baris = [];
        $total = '0.00';

        foreach ($menu->recipes as $recipe) {
            if (! $recipe->item) {
                continue;
            }

            $biaya = $this->biayaBahan($recipe->item, (string) $recipe->qty_bersih, (string) $recipe->yield_persen);
            $baris[] = array_merge($biaya, [
                'id_recipe' => (int) $recipe->id_recipe,
                'id_item' => (int) $recipe->id_item,
                'nama' => (string) $recipe->item->nama,
                'kode' => (string) $recipe->item->kode,
            ]);
            $total = bcadd($total, $biaya['biaya'], 2);
        }

        return ['baris' => $baris, 'total_hpp' => $total];
    }

    public function hppStandar(Menu $menu): string
    {
        return $this->rincianMenu($menu)['total_hpp'];
    }
}
