<?php

namespace Database\Factories;

use App\Enums\PeriodeStatus;
use App\Models\Period;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Period>
 */
class PeriodFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'bulan' => fake()->numberBetween(1, 12),
            'tahun' => 2026,
            'status' => PeriodeStatus::BUKA,
        ];
    }
}
