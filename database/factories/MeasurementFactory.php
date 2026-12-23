<?php

namespace Database\Factories;

use App\Models\Measurement;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Measurement>
 */
class MeasurementFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'kode' => strtoupper(fake()->unique()->bothify('UOM-###')),
            'nama' => fake()->unique()->words(2, true),
            'simbol' => 'kg',
            'deskripsi' => null,
            'aktif' => true,
        ];
    }
}
