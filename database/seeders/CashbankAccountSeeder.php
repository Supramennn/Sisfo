<?php

namespace Database\Seeders;

use App\Enums\TipeKasBank;
use App\Models\Account;
use App\Models\CashbankAccount;
use Illuminate\Database\Seeder;

class CashbankAccountSeeder extends Seeder
{
    public function run(): void
    {
        $akun = Account::query()->pluck('id_akun', 'kode');
        $data = [
            ['kode_akun' => '1-1100', 'nama' => 'Kas', 'tipe' => TipeKasBank::KAS],
            ['kode_akun' => '1-1200', 'nama' => 'Bank', 'tipe' => TipeKasBank::BANK],
        ];

        foreach ($data as $baris) {
            if (! isset($akun[$baris['kode_akun']])) {
                continue;
            }

            CashbankAccount::query()->updateOrCreate(
                ['nama' => $baris['nama'], 'id_akun' => $akun[$baris['kode_akun']]],
                ['tipe' => $baris['tipe']->value],
            );
        }
    }
}
