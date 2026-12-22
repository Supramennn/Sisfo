<?php

namespace Database\Factories;

use App\Enums\ItemKategori;
use App\Models\Item;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Item>
 */
class ItemFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'kode' => strtoupper(fake()->unique()->bothify('ITM-###??')),
            'nama' => fake()->unique()->words(2, true),
            'kategori' => ItemKategori::SEAFOOD,
            'satuan_beli' => 'kg',
            'satuan_pakai' => 'g',
            'konversi' => '1000.000',
            'shelf_life_hari' => 3,
            'stok_min' => '500.000',
            'harga_beli_terakhir' => '400000.00',
            'aktif' => true,
        ];
    }

    public function seafood(): static
    {
        return $this->state(fn () => [
            'kategori' => ItemKategori::SEAFOOD,
            'satuan_beli' => 'kg',
            'satuan_pakai' => 'g',
            'konversi' => '1000.000',
            'shelf_life_hari' => 3,
        ]);
    }
}
