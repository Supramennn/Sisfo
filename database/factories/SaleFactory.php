<?php

namespace Database\Factories;

use App\Enums\MetodeBayar;
use App\Enums\StatusSale;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Sale>
 */
class SaleFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'no_sale' => 'SL-'.fake()->unique()->numerify('####'),
            'tgl' => now()->toDateString(),
            'id_user' => User::factory(),
            'subtotal' => '100000.00',
            'pb1' => '10000.00',
            'total' => '110000.00',
            'metode_bayar' => MetodeBayar::TUNAI,
            'status' => StatusSale::SELESAI,
        ];
    }
}
