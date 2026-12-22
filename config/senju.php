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
];
