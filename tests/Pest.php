<?php

use App\Enums\Peran;
use App\Models\Batch;
use App\Models\GrItem;
use App\Models\Item;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class)->in('Feature');

function buatPengguna(Peran $peran, array $atribut = []): User
{
    return User::factory()->peran($peran)->create($atribut);
}

function idPeran(Peran $peran): int
{
    return Role::findOrCreate($peran->value, 'web')->id_role;
}

function buatBatchStok(
    Item $item,
    Warehouse $warehouse,
    string $qty = '2.000',
    string $harga = '400000.00',
    ?string $kedaluwarsa = null,
    ?string $noBatch = null,
    ?string $tglTerima = null,
): Batch {
    $tglTerima ??= CarbonImmutable::now()->toDateString();
    $kedaluwarsa ??= CarbonImmutable::now()->addDays(3)->toDateString();

    $grItem = GrItem::factory()->create([
        'id_item' => $item->id_item,
        'qty_diterima' => $qty,
        'harga_satuan' => $harga,
    ]);

    $batch = Batch::factory()->create([
        'id_item' => $item->id_item,
        'id_gr_item' => $grItem->id_gr_item,
        'no_batch' => $noBatch ?? 'B-'.fake()->unique()->bothify('####'),
        'tgl_terima' => $tglTerima,
        'tgl_kedaluwarsa' => $kedaluwarsa,
        'qty_awal' => $qty,
        'harga_satuan' => $harga,
    ]);

    DB::table('stock_balances')->insert([
        'id_warehouse' => $warehouse->id_warehouse,
        'id_batch' => $batch->id_batch,
        'qty' => bcadd($qty, '0', 3),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    return $batch;
}
