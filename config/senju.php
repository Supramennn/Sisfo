<?php

$peringatan = array_values(array_filter(array_map(
    'intval',
    explode(',', (string) env('SENJU_KEDALUWARSA_PERINGATAN_JAM', '24,48'))
)));

return [
    // Persentase disimpan sebagai string agar perhitungan nominal tetap memakai bcmath.
    'pb1_persen' => (string) env('SENJU_PB1_PERSEN', '10'),
    'opname_toleransi_persen' => (string) env('SENJU_OPNAME_TOLERANSI_PERSEN', '2'),
    'kedaluwarsa_peringatan_jam' => $peringatan ?: [24, 48],
    'suhu_terima_maks_c' => (float) env('SENJU_SUHU_TERIMA_MAKS_C', 5),
    'login_max_attempts' => (int) env('SENJU_LOGIN_MAX_ATTEMPTS', 5),
    'login_decay_detik' => (int) env('SENJU_LOGIN_DECAY_DETIK', 60),
    'demo_password' => env('SENJU_DEMO_PASSWORD'),
    // Penjualan memotong stok dari lokasi yang ditentukan jenis menu (BR-04).
    'warehouse_penjualan' => [
        'PAKET' => env('SENJU_WAREHOUSE_PAKET', 'KITCHEN'),
        'ALA_CARTE' => env('SENJU_WAREHOUSE_ALA_CARTE', 'KITCHEN'),
        'MINUMAN' => env('SENJU_WAREHOUSE_MINUMAN', 'BAR'),
    ],
    // Pemilihan akun kas/bank mengikuti tipe pada cashbank_accounts.
    'kasbank_metode_bayar' => [
        'TUNAI' => env('SENJU_KASBANK_TUNAI', 'KAS'),
        'KARTU' => env('SENJU_KASBANK_KARTU', 'BANK'),
        'QRIS' => env('SENJU_KASBANK_QRIS', 'BANK'),
    ],
    // Ekspor laporan besar (Excel/PDF) diproses lewat queue dan disimpan di disk ini.
    'laporan_disk' => env('SENJU_LAPORAN_DISK', 'local'),
    'laporan_notifikasi_maks' => (int) env('SENJU_LAPORAN_NOTIFIKASI_MAKS', 10),
    // Bukti penerimaan disimpan privat di disk non-publik, satu berkas per penerimaan.
    'bukti_penerimaan_disk' => env('SENJU_BUKTI_PENERIMAAN_DISK', 'local'),
    'bukti_penerimaan_maks_kb' => (int) env('SENJU_BUKTI_PENERIMAAN_MAKS_KB', 5120),
    'bukti_penerimaan_mimes' => ['pdf', 'jpg', 'jpeg', 'png'],
    'bukti_penerimaan_mimetypes' => ['application/pdf', 'image/jpeg', 'image/png'],
];
