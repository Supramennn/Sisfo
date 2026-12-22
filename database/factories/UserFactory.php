<?php

namespace Database\Factories;

use App\Enums\Peran;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    public const PASSWORD_DEMO = 'Rahasia#12345';

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'id_role' => fn () => Role::findOrCreate(Peran::SALES->value)->id_role,
            'nama' => fake()->name(),
            'username' => fake()->unique()->regexify('[a-z]{6}[0-9]{3}'),
            'password_hash' => self::PASSWORD_DEMO,
            'aktif' => true,
        ];
    }

    public function peran(Peran $peran): static
    {
        return $this->state(fn () => [
            'id_role' => Role::findOrCreate($peran->value)->id_role,
        ]);
    }

    public function nonaktif(): static
    {
        return $this->state(fn () => ['aktif' => false]);
    }
}
