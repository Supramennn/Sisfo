<?php

namespace Database\Factories;

use App\Enums\JenisWaste;
use App\Models\Batch;
use App\Models\Waste;
use App\Models\WasteItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<WasteItem>
 */
class WasteItemFactory extends Factory
{
    public function definition(): array
    {
        return [
            'id_waste' => Waste::factory(),
            'id_batch' => Batch::factory(),
            'jenis' => JenisWaste::RUSAK,
            'qty' => '1.000',
            'nilai' => '400000.00',
        ];
    }
}
