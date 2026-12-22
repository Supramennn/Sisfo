<?php

namespace Database\Factories;

use App\Models\Batch;
use App\Models\GrItem;
use App\Models\Item;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Batch>
 */
class BatchFactory extends Factory
{
    public function definition(): array
    {
        return [
            'id_item' => Item::factory(),
            'id_gr_item' => GrItem::factory(),
            'no_batch' => fake()->bothify('B-####??'),
            'tgl_terima' => now()->toDateString(),
            'tgl_kedaluwarsa' => now()->addDays(3)->toDateString(),
            'qty_awal' => '1.000',
            'harga_satuan' => '400000.00',
        ];
    }
}
