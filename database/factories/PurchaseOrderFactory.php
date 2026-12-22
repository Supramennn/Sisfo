<?php

namespace Database\Factories;

use App\Enums\Peran;
use App\Enums\StatusPo;
use App\Models\PurchaseOrder;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PurchaseOrder>
 */
class PurchaseOrderFactory extends Factory
{
    public function definition(): array
    {
        return [
            'no_po' => 'PO-'.str_pad((string) fake()->unique()->numberBetween(1, 9999), 4, '0', STR_PAD_LEFT),
            'id_supplier' => Supplier::factory(),
            'id_user' => fn () => User::factory()->create(['id_role' => Role::findOrCreate(Peran::PURCHASING->value)->id_role])->id_user,
            'tgl_po' => now()->toDateString(),
            'tgl_dibutuhkan' => now()->addDay()->toDateString(),
            'status' => StatusPo::DRAFT,
            'total' => '0.00',
        ];
    }
}
