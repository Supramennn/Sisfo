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

    // Impor transaksi: pengguna default, periode, ukuran batch, dan toleransi pembulatan jurnal.
    'import_user_id' => (int) env('LEGACY_IMPORT_USER_ID', 1),
    'periode_awal' => env('LEGACY_PERIODE_AWAL', '2016-01'),
    'periode_akhir' => env('LEGACY_PERIODE_AKHIR', '2026-12'),
    'impor_batch_size' => (int) env('LEGACY_IMPOR_BATCH_SIZE', 200),
    'jurnal_toleransi_pembulatan' => env('LEGACY_JURNAL_TOLERANSI_PEMBULATAN', '0.01'),
    'jurnal_ref_tipe' => env('LEGACY_JURNAL_REF_TIPE', 'MIGRASI_LEGACY'),
    'jurnal_prefix_otomatis' => ['JVA'],

    // Pemetaan kd_bank legacy ke enum MetodeBayar. Nilai kosong dianggap tunai.
    'penjualan_metode_bayar' => [
        'qris_prefix' => ['QR'],
        'tunai_contains' => ['CASH', 'TUNAI'],
        'kosong' => 'TUNAI',
        'default' => 'KARTU',
    ],

    // Batch saldo awal dari opname terakhir: kedaluwarsa N hari sejak tanggal impor.
    'saldo_awal_kedaluwarsa_hari' => (int) env('LEGACY_SALDO_AWAL_KEDALUWARSA_HARI', 30),
    'saldo_awal_supplier_nama' => env('LEGACY_SALDO_AWAL_SUPPLIER_NAMA', 'Saldo Awal Legacy'),
    'saldo_awal_suhu_terima' => (string) env('LEGACY_SALDO_AWAL_SUHU_TERIMA', '0.00'),
    'saldo_awal_ref_tipe' => env('LEGACY_SALDO_AWAL_REF_TIPE', 'SALDO_AWAL'),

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
