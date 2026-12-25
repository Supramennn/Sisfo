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
            'penerimaan_barang:SEAFOOD' => [['1-1300', '2-1100']],
            'penerimaan_barang:KERING' => [['1-1310', '2-1100']],
            'penerimaan_barang:MINUMAN' => [['1-1320', '2-1100']],

            'pembayaran_supplier' => [['2-1100', '1-1200']],
            'pembayaran_supplier:KAS' => [['2-1100', '1-1100']],
            'pembayaran_supplier:BANK' => [['2-1100', '1-1200']],

            'penjualan' => [['1-1100', '4-1000'], ['1-1100', '2-1200']],
            'penjualan_pendapatan' => [['1-1100', '4-1000']],
            'penjualan_pendapatan:KAS' => [['1-1100', '4-1000']],
            'penjualan_pendapatan:BANK' => [['1-1200', '4-1000']],
            'penjualan_pb1' => [['1-1100', '2-1200']],
            'penjualan_pb1:KAS' => [['1-1100', '2-1200']],
            'penjualan_pb1:BANK' => [['1-1200', '2-1200']],

            'retur_penjualan_pendapatan' => [['4-1000', '1-1100']],
            'retur_penjualan_pendapatan:KAS' => [['4-1000', '1-1100']],
            'retur_penjualan_pendapatan:BANK' => [['4-1000', '1-1200']],
            'retur_penjualan_pb1' => [['2-1200', '1-1100']],
            'retur_penjualan_pb1:KAS' => [['2-1200', '1-1100']],
            'retur_penjualan_pb1:BANK' => [['2-1200', '1-1200']],

            'hpp_penjualan' => [['5-1000', '1-1300']],
            'hpp_penjualan:SEAFOOD' => [['5-1000', '1-1300']],
            'hpp_penjualan:KERING' => [['5-1000', '1-1310']],
            'hpp_penjualan:MINUMAN' => [['5-1000', '1-1320']],

            'retur_hpp_penjualan' => [['1-1300', '5-1000']],
            'retur_hpp_penjualan:SEAFOOD' => [['1-1300', '5-1000']],
            'retur_hpp_penjualan:KERING' => [['1-1310', '5-1000']],
            'retur_hpp_penjualan:MINUMAN' => [['1-1320', '5-1000']],

            'waste_trimming' => [['5-2000', '1-1300']],
            'waste_trimming:SEAFOOD' => [['5-2000', '1-1300']],
            'waste_trimming:KERING' => [['5-2000', '1-1310']],
            'waste_trimming:MINUMAN' => [['5-2000', '1-1320']],

            'opname_kurang' => [['5-3000', '1-1300']],
            'opname_kurang:SEAFOOD' => [['5-3000', '1-1300']],
            'opname_kurang:KERING' => [['5-3000', '1-1310']],
            'opname_kurang:MINUMAN' => [['5-3000', '1-1320']],
            'opname_lebih' => [['1-1300', '5-3000']],
            'opname_lebih:SEAFOOD' => [['1-1300', '5-3000']],
            'opname_lebih:KERING' => [['1-1310', '5-3000']],
            'opname_lebih:MINUMAN' => [['1-1320', '5-3000']],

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
