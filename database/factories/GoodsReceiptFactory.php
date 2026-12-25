<?php

namespace Database\Factories;

use App\Enums\Peran;
use App\Enums\StatusBayar;
use App\Enums\StatusPenerimaan;
use App\Models\GoodsReceipt;
use App\Models\PurchaseOrder;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<GoodsReceipt>
 */
class GoodsReceiptFactory extends Factory
{
    public function definition(): array
    {
        return [
            'no_gr' => 'GR-'.str_pad((string) fake()->unique()->numberBetween(1, 9999), 4, '0', STR_PAD_LEFT),
            'id_po' => PurchaseOrder::factory(),
            'id_warehouse' => Warehouse::factory(),
            'id_user' => fn () => User::factory()->create(['id_role' => Role::findOrCreate(Peran::INVENTORY->value)->id_role])->id_user,
            'tgl_terima' => now()->toDateString(),
            'no_faktur_supplier' => fake()->bothify('INV-####??'),
            'suhu_terima' => '3.00',
            'status_bayar' => StatusBayar::BELUM_LUNAS,
            'status' => StatusPenerimaan::SELESAI,
        ];
    }
}
