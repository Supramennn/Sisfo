<?php

namespace Database\Factories;

use App\Enums\JenisMenu;
use App\Models\Menu;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Menu>
 */
class MenuFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'nama' => fake()->unique()->words(3, true),
            'jenis' => JenisMenu::ALA_CARTE,
            'harga_jual' => '45000.00',
            'aktif' => true,
        ];
    }

    public function paket(): static
    {
        return $this->state(fn () => ['jenis' => JenisMenu::PAKET, 'harga_jual' => '1500000.00']);
    }

    public function minuman(): static
    {
        return $this->state(fn () => ['jenis' => JenisMenu::MINUMAN, 'harga_jual' => '35000.00']);
    }
}
