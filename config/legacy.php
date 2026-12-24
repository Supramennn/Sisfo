<?php

return [
    // Koneksi SQL Server legacy Sisfokom (sisfo_bams). Dipakai scripts/legacy-export.ps1 lewat env.
    'host' => env('LEGACY_DB_HOST', '127.0.0.1'),
    'port' => env('LEGACY_DB_PORT', '1433'),
    'database' => env('LEGACY_DB_DATABASE', 'sisfo_bams'),
    'username' => env('LEGACY_DB_USERNAME', 'sa'),
    'password' => env('LEGACY_DB_PASSWORD'),

    // Folder CSV hasil ekspor dari SQL Server (diabaikan git).
    'export_dir' => storage_path('app/legacy-export'),

    // Nilai awal untuk kolom baru yang tidak tersedia di database legacy.
    'default_shelf_life_hari' => (int) env('LEGACY_DEFAULT_SHELF_LIFE_HARI', 7),
    'default_satuan' => env('LEGACY_DEFAULT_SATUAN', 'PCS'),
    'default_kategori' => env('LEGACY_DEFAULT_KATEGORI', 'KERING'),
    'default_konversi' => '1.000',
    'default_stok_min' => '0.000',

    // Pemetaan tipe gudang legacy ke WarehouseTipe baru.
    'warehouse_tipe' => [
        'BAM' => 'KITCHEN',
        'BEVERAGE' => 'BAR',
        'LUAR' => 'KERING',
        'SAKE' => 'BAR',
        'SENJU' => 'KITCHEN',
        'TEPPANYAKI' => 'KITCHEN',
        'WINE' => 'BAR',
    ],
    'warehouse_tipe_default' => 'CHILLER',

    // Pemetaan golongan COA legacy ke AkunTipe baru.
    'account_tipe_golongan' => [
        'ASSETS' => 'ASET',
        'LIABILITIES' => 'KEWAJIBAN',
        'CAPITAL' => 'EKUITAS',
        'REVENUE' => 'PENDAPATAN',
        'COGS' => 'BEBAN',
        'EXPENSES' => 'BEBAN',
        'OTHER' => 'BEBAN',
    ],
    'account_tipe_default' => 'BEBAN',
    // Akun golongan OTHER yang sebenarnya pendapatan (bukan beban).
    'account_pendapatan_other' => ['7.01.', '7.02.', '7.10.', '7.11.'],

    // Pemetaan kode tipe kas/bank legacy ke TipeKasBank baru.
    'cashbank_tipe' => [
        1 => 'KAS',
        2 => 'BANK',
    ],
    'cashbank_tipe_default' => 'KAS',

    // Daftar tabel legacy yang boleh disinkronkan (whitelist).
    'tables' => [
        'ms_barang',
        'ms_satuan',
        'ms_supplier',
        'ms_customer',
        'ms_gudang',
        'ms_kas_bank',
        'ms_coa',
        'ms_biaya',
        'ms_hutang',
        'ms_piutang',
        'ms_setting',
        'tbl_master_gl',
        'temp_master_gl',
        'trx_pembelian_h',
        'trx_pembelian_det',
        'trx_penjualan_h',
        'trx_penjualan_det',
        'trx_opname_h',
        'trx_opname_det',
        'trx_jv_h',
        'trx_jv_det',
        'trx_biaya',
        'trx_deposit',
        'trx_pelunasan_hutang_h',
        'trx_pelunasan_hutang_det',
        'trx_pelunasan_piutang_h',
        'trx_pelunasan_piutang_det',
    ],
];
