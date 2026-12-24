<?php

use App\Models\Account;
use App\Models\CashbankAccount;
use App\Models\Item;
use App\Models\LegacyIdMap;
use App\Models\Measurement;
use App\Models\Supplier;
use App\Models\Warehouse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

beforeEach(function () {
    $this->legacyDir = storage_path('framework/testing/legacy-export');
    File::ensureDirectoryExists($this->legacyDir);
    config(['legacy.export_dir' => $this->legacyDir]);
});

afterEach(function () {
    File::deleteDirectory(storage_path('framework/testing/legacy-export'));
});

it('memuat CSV ekspor ke tabel cermin legacy dan mengganti isi lama', function () {
    DB::table('ms_satuan')->insert([
        'kd_satuan' => 'LAMA',
        'nm_satuan' => 'Satuan lama',
    ]);

    file_put_contents(
        $this->legacyDir.'/ms_satuan.csv',
        "kd_satuan,nm_satuan,stat\nKG,Kilogram,\\N\nBTL,\"Botol, Kaca\",0\n",
    );

    $this->artisan('legacy:sync', [
        '--path' => $this->legacyDir,
        '--tables' => 'ms_satuan',
    ])
        ->expectsOutputToContain('ms_satuan')
        ->assertSuccessful();

    expect(DB::table('ms_satuan')->count())->toBe(2);
    expect(DB::table('ms_satuan')->where('kd_satuan', 'LAMA')->exists())->toBeFalse();

    $kg = DB::table('ms_satuan')->where('kd_satuan', 'KG')->first();
    expect($kg->nm_satuan)->toBe('Kilogram');
    expect($kg->stat)->toBeNull();

    $btl = DB::table('ms_satuan')->where('kd_satuan', 'BTL')->first();
    expect($btl->nm_satuan)->toBe('Botol, Kaca');
    expect((int) $btl->stat)->toBe(0);
});

it('menolak tabel di luar whitelist saat sinkronisasi', function () {
    file_put_contents($this->legacyDir.'/dtproperties.csv', "id,property\n1,test\n");

    $this->artisan('legacy:sync', [
        '--path' => $this->legacyDir,
        '--tables' => 'dtproperties',
    ])
        ->expectsOutputToContain('tidak dikenal')
        ->assertFailed();
});

it('mengimpor master data legacy ke tabel baru secara idempoten', function () {
    DB::table('ms_satuan')->insert([
        ['kd_satuan' => 'KG', 'nm_satuan' => 'Kilogram', 'stat' => null],
        ['kd_satuan' => 'BTL', 'nm_satuan' => 'Botol', 'stat' => null],
    ]);

    DB::table('ms_gudang')->insert([
        ['kd_gudang' => 'SENJU', 'nm_gudang' => 'SENJU', 'stat' => null],
        ['kd_gudang' => 'LUAR', 'nm_gudang' => 'LUAR', 'stat' => null],
    ]);

    DB::table('ms_supplier')->insert([
        [
            'kd_sup' => 'SUP-01',
            'nm_sup' => 'PT Samudra',
            'contact_person' => 'Budi',
            'telp_sup' => '0812',
            'email_sup' => 'a@b.test',
            'add_sup' => 'Jakarta',
            'stat' => 0,
        ],
        [
            'kd_sup' => '',
            'nm_sup' => '',
            'contact_person' => null,
            'telp_sup' => null,
            'email_sup' => null,
            'add_sup' => null,
            'stat' => 0,
        ],
    ]);

    DB::table('ms_coa')->insert([
        ['kd_coa' => '1.1.1.1.01.', 'nm_coa' => 'CASH', 'golongan' => 'ASSETS', 'detail' => 1],
        ['kd_coa' => '1.1.1.2.01.', 'nm_coa' => 'BCA', 'golongan' => 'ASSETS', 'detail' => 1],
        ['kd_coa' => '2.1.1.1.01.', 'nm_coa' => 'HUTANG USAHA', 'golongan' => 'LIABILITIES', 'detail' => 1],
        ['kd_coa' => '3.1.', 'nm_coa' => 'MODAL', 'golongan' => 'CAPITAL', 'detail' => 1],
        ['kd_coa' => '4.01.', 'nm_coa' => 'PENJUALAN', 'golongan' => 'REVENUE', 'detail' => 1],
        ['kd_coa' => '5.01.', 'nm_coa' => 'HPP', 'golongan' => 'COGS', 'detail' => 1],
        ['kd_coa' => '6.01.', 'nm_coa' => 'GAJI', 'golongan' => 'EXPENSES', 'detail' => 1],
        ['kd_coa' => '7.04.', 'nm_coa' => 'BANK CHARGES', 'golongan' => 'OTHER', 'detail' => 1],
        ['kd_coa' => '7.11.', 'nm_coa' => 'OTHER INCOME / PB1', 'golongan' => 'OTHER', 'detail' => 1],
    ]);

    DB::table('ms_kas_bank')->insert([
        ['kd_kas_bank' => 'Cash', 'nm_kas_bank' => 'Cash', 'tipe_kas_bank' => 1, 'kd_coa' => '1.1.1.1.01.'],
        ['kd_kas_bank' => 'BCA', 'nm_kas_bank' => 'BCA', 'tipe_kas_bank' => 2, 'kd_coa' => '1.1.1.2.01.'],
    ]);

    $namaPanjang = 'FEUDI DI SAN MARZANO TRATTURI SAUVIGNON BLANC MALVASIA, SALENTO IGT, PUGLIA, 2011';

    DB::table('ms_barang')->insert([
        [
            'kd_brg' => 'SALMON FRESH',
            'nm_brg1' => 'SALMON FRESH',
            'stat' => 0,
        ],
        [
            'kd_brg' => $namaPanjang,
            'nm_brg1' => $namaPanjang,
            'stat' => 1,
        ],
    ]);

    DB::table('trx_pembelian_h')->insert([
        ['kd_pembelian' => 'PB-1', 'tgl_trx' => '2025-01-01 10:00:00', 'kd_sup' => 'SUP-01'],
        ['kd_pembelian' => 'PB-2', 'tgl_trx' => '2026-12-03 10:00:00', 'kd_sup' => 'SUP-01'],
    ]);

    DB::table('trx_pembelian_det')->insert([
        [
            'kd_pembelian' => 'PB-1',
            'no_urut' => 1,
            'kd_brg' => 'SALMON FRESH',
            'kd_satuan' => 'KG',
            'qty_beli' => 5,
            'harga_beli' => 200000,
        ],
        [
            'kd_pembelian' => 'PB-2',
            'no_urut' => 1,
            'kd_brg' => 'SALMON FRESH',
            'kd_satuan' => 'BTL',
            'qty_beli' => 7,
            'harga_beli' => 230000.555,
        ],
    ]);

    $this->artisan('legacy:import-master')->assertSuccessful();

    expect(Measurement::count())->toBe(3);
    expect(Measurement::where('kode', 'KG')->value('simbol'))->toBe('kg');
    expect(Measurement::where('kode', 'PCS')->where('aktif', true)->exists())->toBeTrue();

    expect(Warehouse::where('nama', 'SENJU')->sole()->tipe->value)->toBe('KITCHEN');
    expect(Warehouse::where('nama', 'LUAR')->sole()->tipe->value)->toBe('KERING');

    $supplier = Supplier::sole();
    expect($supplier->nama)->toBe('PT Samudra');
    expect($supplier->kontak)->toBe('Budi / 0812 / a@b.test');
    expect($supplier->alamat)->toBe('Jakarta');
    expect($supplier->termin_hari)->toBe(0);

    // 14 akun COA bawaan seeder test + 9 akun legacy.
    expect(Account::count())->toBe(23);
    expect(Account::where('kode', '1.1.1.1.01.')->sole()->tipe->value)->toBe('ASET');
    expect(Account::where('kode', '2.1.1.1.01.')->sole()->saldo_normal->value)->toBe('KREDIT');
    expect(Account::where('kode', '4.01.')->sole()->tipe->value)->toBe('PENDAPATAN');
    expect(Account::where('kode', '7.04.')->sole()->tipe->value)->toBe('BEBAN');
    expect(Account::where('kode', '7.11.')->sole()->tipe->value)->toBe('PENDAPATAN');

    $cash = CashbankAccount::where('nama', 'Cash')->sole();
    expect($cash->tipe->value)->toBe('KAS');
    expect($cash->akun->kode)->toBe('1.1.1.1.01.');
    expect(CashbankAccount::where('nama', 'BCA')->sole()->tipe->value)->toBe('BANK');

    $salmon = Item::where('nama', 'SALMON FRESH')->sole();
    expect($salmon->kode)->toBe('SALMON FRESH');
    expect($salmon->aktif)->toBeTrue();
    expect($salmon->kategori->value)->toBe('KERING');
    expect($salmon->satuan_beli)->toBe('btl');
    expect($salmon->satuan_pakai)->toBe('btl');
    expect($salmon->satuanBeli?->kode)->toBe('BTL');
    expect(bccomp((string) $salmon->harga_beli_terakhir, '230000.56', 2))->toBe(0);
    expect(bccomp((string) $salmon->stok_min, '0', 3))->toBe(0);
    expect(bccomp((string) $salmon->konversi, '1', 3))->toBe(0);

    $panjang = Item::where('nama', $namaPanjang)->sole();
    expect(mb_strlen($panjang->kode))->toBe(30);
    expect($panjang->aktif)->toBeFalse();
    expect($panjang->satuan_beli)->toBe('pcs');
    expect($panjang->satuanBeli?->kode)->toBe('PCS');
    expect(bccomp((string) $panjang->harga_beli_terakhir, '0', 2))->toBe(0);

    expect(LegacyIdMap::count())->toBe(18);
    expect(LegacyIdMap::where('legacy_table', 'ms_barang')->where('legacy_key', $namaPanjang)->value('new_id'))
        ->toBe($panjang->id_item);

    $this->artisan('legacy:import-master')->assertSuccessful();

    expect(Measurement::count())->toBe(3);
    expect(Warehouse::count())->toBe(2);
    expect(Supplier::count())->toBe(1);
    expect(Account::count())->toBe(23);
    expect(CashbankAccount::count())->toBe(4);
    expect(Item::count())->toBe(2);
    expect(LegacyIdMap::count())->toBe(18);
    expect(Item::where('nama', 'SALMON FRESH')->sole()->id_item)->toBe($salmon->id_item);
});
