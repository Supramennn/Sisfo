<?php

namespace Database\Factories;

use App\Enums\Peran;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\Waste;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Waste>
 */
class WasteFactory extends Factory
{
    public function definition(): array
    {
        return [
            'tgl' => now()->toDateString(),
            'id_warehouse' => Warehouse::factory(),
            'id_user' => fn () => User::factory()->create(['id_role' => Role::findOrCreate(Peran::INVENTORY->value)->id_role])->id_user,
            'catatan' => 'Contoh alasan waste',
        ];
    }
}
