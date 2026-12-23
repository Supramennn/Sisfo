<?php

namespace Database\Seeders;

use App\Enums\ItemKategori;
use App\Enums\JenisMenu;
use App\Enums\Peran;
use App\Enums\PeriodeStatus;
use App\Enums\WarehouseTipe;
use App\Models\Item;
use App\Models\Measurement;
use App\Models\Menu;
use App\Models\Period;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class DemoSeeder extends Seeder
{
    public function run(): void
    {
        $password = config('senju.demo_password');

        if (! is_string($password) || $password === '') {
            $password = Str::password(16);
            $this->command?->warn('SENJU_DEMO_PASSWORD kosong. Kata sandi demo acak: '.$password);
        }

        $this->seedPengguna($password);
        $this->seedSupplier();
        $this->seedWarehouse();
        $this->seedItem();
        $this->seedMenu();
        $this->seedPeriode();
    }

    private function seedPengguna(string $password): void
    {
        $demo = [
            [Peran::MANAJER_AKUNTANSI, 'manajer', 'Rina Kartika'],
            [Peran::INVENTORY, 'inventory', 'Budi Santoso'],
            [Peran::PURCHASING, 'purchasing', 'Sari Wulandari'],
            [Peran::SALES, 'sales', 'Andi Pratama'],
            [Peran::FINANCE, 'finance', 'Dewi Lestari'],
        ];

        foreach ($demo as [$peran, $username, $nama]) {
            $role = Role::findOrCreate($peran->value, 'web');

            User::query()->updateOrCreate(
                ['username' => $username],
                [
                    'id_role' => $role->id_role,
                    'nama' => $nama,
                    'password_hash' => $password,
                    'aktif' => true,
                ],
            );
        }
    }

    private function seedSupplier(): void
    {
        $suppliers = [
            ['nama' => 'CV Samudra Segar', 'kontak' => '0812-0000-1001', 'alamat' => 'Jakarta Utara', 'termin_hari' => 14],
            ['nama' => 'PT Nusantara Laut', 'kontak' => '0812-0000-1002', 'alamat' => 'Tangerang', 'termin_hari' => 30],
            ['nama' => 'Toko Bahan Kering Makmur', 'kontak' => '0812-0000-1003', 'alamat' => 'Jakarta Selatan', 'termin_hari' => 7],
        ];

        foreach ($suppliers as $supplier) {
            Supplier::query()->updateOrCreate(['nama' => $supplier['nama']], $supplier);
        }
    }

    private function seedWarehouse(): void
    {
        $warehouses = [
            ['nama' => 'Gudang Kering', 'tipe' => WarehouseTipe::KERING],
            ['nama' => 'Chiller Seafood', 'tipe' => WarehouseTipe::CHILLER],
            ['nama' => 'Bar', 'tipe' => WarehouseTipe::BAR],
            ['nama' => 'Kitchen', 'tipe' => WarehouseTipe::KITCHEN],
        ];

        foreach ($warehouses as $warehouse) {
            Warehouse::query()->updateOrCreate(
                ['nama' => $warehouse['nama']],
                ['tipe' => $warehouse['tipe']->value],
            );
        }
    }

    private function seedItem(): void
    {
        $items = [
            ['kode' => 'SJ-SLM-01', 'nama' => 'Salmon Norwegia', 'kategori' => ItemKategori::SEAFOOD, 'satuan_beli' => 'kg', 'satuan_pakai' => 'g', 'konversi' => '1000.000', 'shelf_life_hari' => 3, 'stok_min' => '2000.000', 'harga_beli_terakhir' => '400000.00'],
            ['kode' => 'SJ-TNA-01', 'nama' => 'Tuna Bluefin', 'kategori' => ItemKategori::SEAFOOD, 'satuan_beli' => 'kg', 'satuan_pakai' => 'g', 'konversi' => '1000.000', 'shelf_life_hari' => 2, 'stok_min' => '1000.000', 'harga_beli_terakhir' => '650000.00'],
            ['kode' => 'SJ-HMC-01', 'nama' => 'Hamachi', 'kategori' => ItemKategori::SEAFOOD, 'satuan_beli' => 'kg', 'satuan_pakai' => 'g', 'konversi' => '1000.000', 'shelf_life_hari' => 2, 'stok_min' => '1000.000', 'harga_beli_terakhir' => '520000.00'],
            ['kode' => 'SJ-IKR-01', 'nama' => 'Ikura', 'kategori' => ItemKategori::SEAFOOD, 'satuan_beli' => 'kg', 'satuan_pakai' => 'g', 'konversi' => '1000.000', 'shelf_life_hari' => 2, 'stok_min' => '200.000', 'harga_beli_terakhir' => '1800000.00'],
            ['kode' => 'KR-NRI-01', 'nama' => 'Nori', 'kategori' => ItemKategori::KERING, 'satuan_beli' => 'pack', 'satuan_pakai' => 'lembar', 'konversi' => '50.000', 'shelf_life_hari' => 180, 'stok_min' => '100.000', 'harga_beli_terakhir' => '45000.00'],
            ['kode' => 'KR-SHY-01', 'nama' => 'Shoyu', 'kategori' => ItemKategori::KERING, 'satuan_beli' => 'botol', 'satuan_pakai' => 'ml', 'konversi' => '1000.000', 'shelf_life_hari' => 365, 'stok_min' => '2000.000', 'harga_beli_terakhir' => '85000.00'],
            ['kode' => 'MN-OCH-01', 'nama' => 'Ocha', 'kategori' => ItemKategori::MINUMAN, 'satuan_beli' => 'botol', 'satuan_pakai' => 'ml', 'konversi' => '1000.000', 'shelf_life_hari' => 180, 'stok_min' => '3000.000', 'harga_beli_terakhir' => '60000.00'],
        ];

        foreach ($items as $item) {
            $satuanBeli = Measurement::query()->where('simbol', $item['satuan_beli'])->value('id_measurement');
            $satuanPakai = Measurement::query()->where('simbol', $item['satuan_pakai'])->value('id_measurement');

            Item::query()->updateOrCreate(
                ['kode' => $item['kode']],
                array_merge($item, [
                    'kategori' => $item['kategori']->value,
                    'aktif' => true,
                    'id_satuan_beli' => $satuanBeli,
                    'id_satuan_pakai' => $satuanPakai,
                ]),
            );
        }
    }

    private function seedMenu(): void
    {
        $items = Item::query()->pluck('id_item', 'kode');
        $menus = [
            [
                'nama' => 'Omakase Senju', 'jenis' => JenisMenu::PAKET, 'harga_jual' => '1500000.00',
                'resep' => [
                    ['SJ-SLM-01', '50.000', '70.00'],
                    ['SJ-TNA-01', '40.000', '75.00'],
                    ['SJ-HMC-01', '35.000', '75.00'],
                    ['KR-NRI-01', '1.000', '100.00'],
                    ['KR-SHY-01', '15.000', '100.00'],
                ],
            ],
            [
                'nama' => 'Nigiri Salmon', 'jenis' => JenisMenu::ALA_CARTE, 'harga_jual' => '45000.00',
                'resep' => [['SJ-SLM-01', '25.000', '70.00']],
            ],
            [
                'nama' => 'Ocha', 'jenis' => JenisMenu::MINUMAN, 'harga_jual' => '35000.00',
                'resep' => [['MN-OCH-01', '150.000', '100.00']],
            ],
        ];

        foreach ($menus as $data) {
            $menu = Menu::query()->updateOrCreate(
                ['nama' => $data['nama']],
                [
                    'jenis' => $data['jenis']->value,
                    'harga_jual' => $data['harga_jual'],
                    'aktif' => true,
                ],
            );

            foreach ($data['resep'] as [$kode, $qty, $yield]) {
                if (! isset($items[$kode])) {
                    continue;
                }

                $menu->recipes()->updateOrCreate(
                    ['id_item' => $items[$kode]],
                    ['qty_bersih' => $qty, 'yield_persen' => $yield],
                );
            }
        }
    }

    private function seedPeriode(): void
    {
        Period::query()->updateOrCreate(
            ['bulan' => now()->month, 'tahun' => now()->year],
            ['status' => PeriodeStatus::BUKA->value],
        );
    }
}
