<?php

namespace Database\Factories;

use App\Enums\Peran;
use App\Enums\StatusPurchaseList;
use App\Models\PurchaseList;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PurchaseList>
 */
class PurchaseListFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'no_list' => 'PL-'.str_pad((string) fake()->unique()->numberBetween(1, 9999), 4, '0', STR_PAD_LEFT),
            'tgl' => now()->toDateString(),
            'id_supplier' => Supplier::factory(),
            'id_user' => fn () => User::factory()->create([
                'id_role' => Role::findOrCreate(Peran::PURCHASING->value)->id_role,
            ])->id_user,
            'id_po' => null,
            'catatan' => null,
            'status' => StatusPurchaseList::DRAFT,
            'total' => '0.00',
            'tgl_posting' => null,
        ];
    }
}
