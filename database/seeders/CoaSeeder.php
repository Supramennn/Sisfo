<?php

namespace Database\Seeders;

use App\Enums\AkunTipe;
use App\Enums\SaldoNormal;
use App\Models\Account;
use Illuminate\Database\Seeder;

class CoaSeeder extends Seeder
{
    /**
     * @return array<int, array{kode: string, nama: string, tipe: AkunTipe, saldo_normal: SaldoNormal}>
     */
    public static function akun(): array
    {
        $debit = SaldoNormal::DEBIT;
        $kredit = SaldoNormal::KREDIT;

        return [
            ['kode' => '1-1100', 'nama' => 'Kas', 'tipe' => AkunTipe::ASET, 'saldo_normal' => $debit],
            ['kode' => '1-1200', 'nama' => 'Bank', 'tipe' => AkunTipe::ASET, 'saldo_normal' => $debit],
            ['kode' => '1-1300', 'nama' => 'Persediaan Seafood dan Bahan Segar', 'tipe' => AkunTipe::ASET, 'saldo_normal' => $debit],
            ['kode' => '1-1310', 'nama' => 'Persediaan Bahan Kering', 'tipe' => AkunTipe::ASET, 'saldo_normal' => $debit],
            ['kode' => '1-1320', 'nama' => 'Persediaan Minuman', 'tipe' => AkunTipe::ASET, 'saldo_normal' => $debit],
            ['kode' => '2-1100', 'nama' => 'Hutang Usaha', 'tipe' => AkunTipe::KEWAJIBAN, 'saldo_normal' => $kredit],
            ['kode' => '2-1200', 'nama' => 'Hutang PB1', 'tipe' => AkunTipe::KEWAJIBAN, 'saldo_normal' => $kredit],
            ['kode' => '3-1000', 'nama' => 'Modal', 'tipe' => AkunTipe::EKUITAS, 'saldo_normal' => $kredit],
            ['kode' => '3-2000', 'nama' => 'Laba Ditahan', 'tipe' => AkunTipe::EKUITAS, 'saldo_normal' => $kredit],
            ['kode' => '4-1000', 'nama' => 'Pendapatan Omakase', 'tipe' => AkunTipe::PENDAPATAN, 'saldo_normal' => $kredit],
            ['kode' => '4-1100', 'nama' => 'Pendapatan Minuman dan A la Carte', 'tipe' => AkunTipe::PENDAPATAN, 'saldo_normal' => $kredit],
            ['kode' => '5-1000', 'nama' => 'Harga Pokok Penjualan', 'tipe' => AkunTipe::BEBAN, 'saldo_normal' => $debit],
            ['kode' => '5-2000', 'nama' => 'Biaya Waste dan Susut', 'tipe' => AkunTipe::BEBAN, 'saldo_normal' => $debit],
            ['kode' => '5-3000', 'nama' => 'Selisih Persediaan', 'tipe' => AkunTipe::BEBAN, 'saldo_normal' => $debit],
        ];
    }

    public function run(): void
    {
        foreach (self::akun() as $akun) {
            Account::query()->updateOrCreate(
                ['kode' => $akun['kode']],
                [
                    'nama' => $akun['nama'],
                    'tipe' => $akun['tipe']->value,
                    'saldo_normal' => $akun['saldo_normal']->value,
                ],
            );
        }
    }
}
