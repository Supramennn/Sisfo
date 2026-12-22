<?php

namespace Database\Factories;

use App\Enums\Peran;
use App\Enums\StatusOpname;
use App\Models\Opname;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Opname>
 */
class OpnameFactory extends Factory
{
    public function definition(): array
    {
        return [
            'tgl' => now()->toDateString(),
            'id_warehouse' => Warehouse::factory(),
            'status' => StatusOpname::DRAFT,
            'id_user' => fn () => User::factory()->create(['id_role' => Role::findOrCreate(Peran::INVENTORY->value)->id_role])->id_user,
            'id_approver' => null,
        ];
    }
}
