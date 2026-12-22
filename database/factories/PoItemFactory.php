<?php

namespace Database\Factories;

use App\Models\Item;
use App\Models\PoItem;
use App\Models\PurchaseOrder;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PoItem>
 */
class PoItemFactory extends Factory
{
    public function definition(): array
    {
        return [
            'id_po' => PurchaseOrder::factory(),
            'id_item' => Item::factory(),
            'qty' => '1.000',
            'harga' => '400000.00',
            'subtotal' => '400000.00',
        ];
    }
}
