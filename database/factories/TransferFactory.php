<?php

namespace Database\Factories;

use App\Enums\Peran;
use App\Enums\StatusTransfer;
use App\Models\Role;
use App\Models\Transfer;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Transfer>
 */
class TransferFactory extends Factory
{
    public function definition(): array
    {
        return [
            'no_transfer' => 'TRF-'.str_pad((string) fake()->unique()->numberBetween(1, 9999), 4, '0', STR_PAD_LEFT),
            'wh_asal' => Warehouse::factory(),
            'wh_tujuan' => Warehouse::factory(),
            'id_user' => fn () => User::factory()->create(['id_role' => Role::findOrCreate(Peran::INVENTORY->value)->id_role])->id_user,
            'tgl' => now()->toDateString(),
            'status' => StatusTransfer::DRAFT,
        ];
    }
}
