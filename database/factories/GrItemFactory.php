<?php

namespace Database\Factories;

use App\Models\GoodsReceipt;
use App\Models\GrItem;
use App\Models\Item;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<GrItem>
 */
class GrItemFactory extends Factory
{
    public function definition(): array
    {
        return [
            'id_gr' => GoodsReceipt::factory(),
            'id_item' => Item::factory(),
            'qty_diterima' => '1.000',
            'qty_ditolak' => '0.000',
            'harga_satuan' => '400000.00',
            'alasan_tolak' => null,
        ];
    }
}
