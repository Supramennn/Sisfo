<?php

namespace Database\Seeders;

use App\Models\Measurement;
use Illuminate\Database\Seeder;

class MeasurementSeeder extends Seeder
{
    public function run(): void
    {
        $units = [
            ['kode' => 'KG', 'nama' => 'Kilogram', 'simbol' => 'kg'],
            ['kode' => 'G', 'nama' => 'Gram', 'simbol' => 'g'],
            ['kode' => 'PACK', 'nama' => 'Pack', 'simbol' => 'pack'],
            ['kode' => 'LEMBAR', 'nama' => 'Lembar', 'simbol' => 'lembar'],
            ['kode' => 'BOTOL', 'nama' => 'Botol', 'simbol' => 'botol'],
            ['kode' => 'ML', 'nama' => 'Mililiter', 'simbol' => 'ml'],
            ['kode' => 'PCS', 'nama' => 'Pieces', 'simbol' => 'pcs'],
        ];

        foreach ($units as $unit) {
            Measurement::query()->updateOrCreate(
                ['kode' => $unit['kode']],
                array_merge($unit, ['aktif' => true]),
            );
        }
    }
}
