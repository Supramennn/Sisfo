<?php

namespace Database\Factories;

use App\Enums\AkunTipe;
use App\Enums\SaldoNormal;
use App\Models\Account;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Account>
 */
class AccountFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'kode' => fake()->unique()->numerify('#-####'),
            'nama' => fake()->words(2, true),
            'tipe' => AkunTipe::ASET,
            'saldo_normal' => SaldoNormal::DEBIT,
        ];
    }
}
