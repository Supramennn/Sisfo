<?php

namespace Database\Seeders;

use App\Enums\Peran;
use App\Models\Role;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

class RoleSeeder extends Seeder
{
    /**
     * @return array<string, array<int, string>>
     */
    public static function peta(): array
    {
        return [
            Peran::INVENTORY->value => [
                'item.lihat', 'item.kelola', 'warehouse.lihat', 'purchase.lihat',
                'receipt.kelola', 'stok.lihat', 'opname.kelola', 'waste.kelola', 'transfer.kelola',
                'resep.kelola', 'penjualan.lihat', 'penjualan.approval',
                'measurement.kelola',
            ],
            Peran::PURCHASING->value => [
                'item.lihat', 'supplier.kelola', 'warehouse.lihat', 'purchase.kelola',
                'purchase.lihat', 'receipt.lihat', 'stok.lihat',
                'purchase_list.kelola', 'laporan.purchase',
            ],
            Peran::SALES->value => [
                'penjualan.kelola', 'penjualan.lihat',
            ],
            Peran::FINANCE->value => [
                'akuntansi.lihat', 'jurnal.lihat', 'laporan.lihat', 'kasbank.kelola',
            ],
            Peran::MANAJER_AKUNTANSI->value => [
                'item.lihat', 'supplier.lihat', 'warehouse.kelola', 'akuntansi.lihat', 'akuntansi.kelola',
                'jurnal.lihat', 'laporan.lihat', 'pengguna.kelola', 'audit.lihat', 'approval.opname', 'closing.periode',
            ],
        ];
    }

    public function run(): void
    {
        $registrar = app(PermissionRegistrar::class);
        $registrar->forgetCachedPermissions();

        $semuaIzin = collect(self::peta())->flatten()->unique()->values();

        foreach ($semuaIzin as $permission) {
            Permission::query()->firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }

        // Seeder berjalan tanpa event model, jadi cache izin dibersihkan manual sebelum sinkronisasi.
        $registrar->forgetCachedPermissions();

        foreach (self::peta() as $namaPeran => $permissions) {
            $role = Role::findOrCreate($namaPeran, 'web');
            $role->syncPermissions($permissions);
        }

        $registrar->forgetCachedPermissions();
    }
}
