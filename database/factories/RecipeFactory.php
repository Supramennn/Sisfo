<?php

namespace Database\Factories;

use App\Models\Item;
use App\Models\Menu;
use App\Models\Recipe;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Recipe>
 */
class RecipeFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'id_menu' => Menu::factory(),
            'id_item' => Item::factory(),
            'qty_bersih' => '25.000',
            'yield_persen' => '100.00',
        ];
    }
}
