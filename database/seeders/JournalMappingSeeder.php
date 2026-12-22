<?php

namespace Database\Seeders;

use App\Models\Account;
use App\Models\JournalMapping;
use Illuminate\Database\Seeder;

class JournalMappingSeeder extends Seeder
{
    /**
     * @return array<string, array<int, array{0: string, 1: string}>>
     */
    public static function peta(): array
    {
        return [
            'penerimaan_barang' => [['1-1300', '2-1100']],
            'pembayaran_supplier' => [['2-1100', '1-1200']],
            'penjualan' => [['1-1100', '4-1000'], ['1-1100', '2-1200']],
            'hpp_penjualan' => [['5-1000', '1-1300']],
            'waste_trimming' => [['5-2000', '1-1300']],
            'opname_kurang' => [['5-3000', '1-1300']],
            'opname_lebih' => [['1-1300', '5-3000']],
            'transfer_persediaan' => [
                ['1-1310', '1-1300'], ['1-1320', '1-1300'],
                ['1-1300', '1-1310'], ['1-1300', '1-1320'],
            ],
            'koreksi' => [['2-1100', '1-1300']],
        ];
    }

    public function run(): void
    {
        $akun = Account::query()->pluck('id_akun', 'kode');

        foreach (self::peta() as $event => $baris) {
            foreach ($baris as [$debit, $kredit]) {
                JournalMapping::query()->updateOrCreate(
                    [
                        'event' => $event,
                        'id_akun_debit' => $akun[$debit],
                        'id_akun_kredit' => $akun[$kredit],
                    ],
                    [],
                );
            }
        }
    }
}
