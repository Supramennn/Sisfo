<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

it('membuat tabel cermin legacy Sisfokom tanpa mengganggu tabel baru', function () {
    $legacyTables = [
        'ms_barang', 'ms_satuan', 'ms_supplier', 'ms_customer', 'ms_gudang',
        'ms_kas_bank', 'ms_coa', 'ms_biaya', 'ms_hutang', 'ms_piutang', 'ms_setting',
        'tbl_master_gl', 'temp_master_gl',
        'trx_pembelian_h', 'trx_pembelian_det', 'trx_penjualan_h', 'trx_penjualan_det',
        'trx_opname_h', 'trx_opname_det', 'trx_jv_h', 'trx_jv_det', 'trx_biaya',
        'trx_deposit', 'trx_pelunasan_hutang_h', 'trx_pelunasan_hutang_det',
        'trx_pelunasan_piutang_h', 'trx_pelunasan_piutang_det',
    ];

    foreach ($legacyTables as $tabel) {
        expect(Schema::hasTable($tabel))->toBeTrue("Tabel legacy {$tabel} belum dibuat.");
    }

    expect(Schema::hasTable('dtproperties'))->toBeFalse();

    expect(Schema::hasColumns('ms_barang', [
        'kd_brg', 'nm_brg1', 'nm_brg2', 'tipe_brg', 'group_brg', 'stock_min', 'h_jual', 'stat',
    ]))->toBeTrue();

    expect(Schema::hasColumns('trx_pembelian_h', [
        'kd_pembelian', 'tgl_trx', 'kd_sup', 'no_po', 'subtotal', 'diskon_persen',
        'diskon_nilai', 'total', 'ppn_persen', 'ppn_nilai', 'grand_total', 'stat', 'pos_status',
    ]))->toBeTrue();

    expect(Schema::hasColumns('trx_penjualan_det', [
        'kd_penjualan', 'no_urut', 'kd_brg', 'nm_brg', 'kd_gudang',
        'qty_jual', 'harga_jual', 'diskon', 'total',
    ]))->toBeTrue();

    expect(Schema::hasColumns('tbl_master_gl', array_merge(
        ['kd_coa', 'tahun', 'nm_coa', 'golongan', 'detail', 'open_balance'],
        array_map(fn (int $bulan) => sprintf('saldo%02d', $bulan), range(1, 13)),
    )))->toBeTrue();

    // Tabel dan fitur baru tetap utuh.
    foreach (['items', 'suppliers', 'warehouses', 'accounts', 'measurements', 'purchase_lists', 'opnames', 'sales', 'journals', 'payments'] as $tabelBaru) {
        expect(Schema::hasTable($tabelBaru))->toBeTrue("Tabel baru {$tabelBaru} hilang.");
    }

    DB::table('ms_barang')->insert([
        'kd_brg' => 'SJ-SLM-01',
        'nm_brg1' => 'Salmon',
        'tipe_brg' => 'SEAFOOD',
        'stock_min' => 2.5,
        'h_jual' => 0,
        'stat' => true,
    ]);

    DB::table('trx_pembelian_h')->insert([
        'kd_pembelian' => 'PB-0001',
        'tgl_trx' => '2026-12-01 10:00:00',
        'kd_sup' => 'SUP-01',
        'no_po' => 'PO-0001',
        'grand_total' => 820000,
        'stat' => 1,
        'pos_status' => false,
    ]);

    expect(DB::table('ms_barang')->where('kd_brg', 'SJ-SLM-01')->value('nm_brg1'))->toBe('Salmon');
    expect((int) DB::table('trx_pembelian_h')->where('kd_pembelian', 'PB-0001')->value('stat'))->toBe(1);
});
