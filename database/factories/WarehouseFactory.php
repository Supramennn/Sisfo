<?php

namespace Database\Factories;

use App\Enums\WarehouseTipe;
use App\Models\Warehouse;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Warehouse>
 */
class WarehouseFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'nama' => fake()->unique()->words(2, true),
            'tipe' => WarehouseTipe::CHILLER,
        ];
    }
}
