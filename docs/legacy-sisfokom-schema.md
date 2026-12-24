# Skema Database Legacy Sisfokom (`sisfo_bams`)

Dokumen acuan migrasi data dari aplikasi lama **Sisfo bam.exe** ke aplikasi Laravel SENJU Omakase.

## Aplikasi dan koneksi lama

- Lokasi aplikasi: `C:\Program Files (x86)\Sisfokom\Sisfo bam.exe` (Delphi/Borland BDE).
- Alias BDE di dalam aplikasi: `dbsisfo_bam`.
- DSN ODBC: `dbsisfo_bam` mengarah ke SQL Server `192.168.18.12`, database `sisfo_bams` (SQL Server 2000, versi 8.00.2039).
- Database lain di server yang sama: `sisfo` (DSN `dbsisfo`, dipakai `Sisfokom.exe`).
- Kredensial `sa` tersimpan sebagai teks biasa di DataModule exe. Untuk migrasi, pindahkan kredensial ke `.env`/secret, jangan di-commit.
- SQL Server legacy tidak memiliki foreign key eksplisit; relasi hanya lewat kode (`kd_brg`, `kd_sup`, `kd_gudang`, `kd_coa`, `kd_pembelian`, `kd_penjualan`).

## Tabel legacy di proyek baru

Migrasi `database/migrations/2026_12_23_000002_create_legacy_sisfokom_tables.php` membuat cermin 27 tabel aplikasi legacy di database proyek dengan nama tabel dan kolom yang sama persis, tanpa mengubah tabel baru yang sudah ada. Tabel sistem `dtproperties` tidak dibuat karena hanya tabel diagram SQL Server.

Tujuan tabel cermin ini adalah area pendaratan (staging) data mentah dari `sisfo_bams`, sebelum dipetakan dan divalidasi ke tabel baru (`items`, `suppliers`, `warehouses`, `accounts`, `sales`, `journals`, dan seterusnya).

Ringkasan tabel (jumlah baris di tabel cermin hasil sinkronisasi 24 Desember 2026):

### Master data

| Tabel | Baris | Kolom |
|---|---:|---|
| `ms_barang` | 3.974 | `kd_brg` varchar(100), `nm_brg1` varchar(100), `nm_brg2` varchar(100), `tipe_brg` varchar(20), `group_brg` varchar(20), `stock_min` float, `h_jual` float, `stat` bit |
| `ms_satuan` | 64 | `kd_satuan` varchar(20), `nm_satuan` varchar(20), `stat` bit |
| `ms_supplier` | 234 | `kd_sup` varchar(50), `nm_sup` varchar(50), `contact_person` varchar(50), `add_sup` varchar(100), `telp_sup` varchar(50), `fax_sup` varchar(50), `email_sup` varchar(50), `ket` varchar(100), `stat` bit |
| `ms_customer` | 0 | `kd_cus` varchar(20), `nm_cus` varchar(50), `contact_cus` varchar(50), `add_cus` varchar(99), `telp_cus` varchar(50), `fax_cus` varchar(50), `email_cus` varchar(50), `kd_sales` varchar(20), `ket` varchar(100), `stat` bit |
| `ms_gudang` | 7 | `kd_gudang` varchar(20), `nm_gudang` varchar(50), `alamat_gudang` varchar(50), `simbol` text, `stat` bit, `kd_coa_inventory` varchar(20), `kd_coa_sales` varchar(20), `kd_coa_cogs` varchar(20) |
| `ms_kas_bank` | 16 | `kd_kas_bank` varchar(20), `nm_kas_bank` varchar(50), `tipe_kas_bank` smallint, `kd_coa` varchar(20), `open_balance` float, `open_date` datetime, `stat` bit |
| `ms_coa` | 158 | `kd_coa` varchar(20), `golongan` varchar(50), `nm_coa` varchar(100), `open_balance` float, `open_date` datetime, `detail` bit, `stat` bit |
| `ms_biaya` | 0 | `kd_biaya` varchar(20), `nm_biaya` varchar(50), `coa_num` varchar(20), `ket` varchar(100), `stat` bit |
| `ms_hutang` | 26.769 | `kd_ap` varchar(20), `tgl_trx` datetime, `kd_sup` varchar(50), `kd_pembelian` varchar(20), `nilai` float, `bayar` float, `diskon` float, `stat` bit, `pos_stat` bit |
| `ms_piutang` | 57.584 | `kd_ar` varchar(20), `tgl_trx` datetime, `kd_cus` varchar(50), `kd_shift` varchar(20), `kd_table` varchar(20), `kd_penjualan` varchar(20), `nilai` float, `bayar` float, `diskon` float, `stat` bit, `pos_stat` bit |
| `ms_setting` | 1 | `nomor` int, akun COA (`acc_ar`, `acc_so_foc`, `acc_so_diskon`, `acc_so_service_charge`, `acc_so_ppn`, `acc_ap`, `acc_ap_koreksi`, `acc_ar_diskonrate`, `acc_ar_otherincome`, `acc_ar_koreksi`, `acc_ar_deposit`, `acc_profit_lost`, `acc_returnearning`, `acc_so_tip`) varchar(20), nama pengguna per peran (`inventory1`, `purchasing1`, `sales1`, `finance1`, `accounting1`) varchar(50) |

### Transaksi

| Tabel | Baris | Kolom |
|---|---:|---|
| `trx_pembelian_h` | 30.736 | `kd_pembelian` varchar(20), `tgl_trx` datetime, `kd_sup` varchar(50), `no_po` varchar(50), `subtotal`, `diskon_persen`, `diskon_nilai`, `total`, `ppn_persen`, `ppn_nilai`, `grand_total` float, `stat` smallint, `pos_status` bit |
| `trx_pembelian_det` | 85.652 | `kd_pembelian` varchar(20), `no_urut` int, `kd_brg` varchar(100), `qty_beli` float, `kd_satuan` varchar(20), `kd_gudang` varchar(50), `harga_beli` float, `total` float |
| `trx_penjualan_h` | 57.757 | `kd_penjualan` varchar(20), `tgl_trx` datetime, `kd_kasir`, `kd_cus`, `kd_shift`, `slsgroup`, `kd_sales`, `kd_table`, `kd_bank` varchar(50), `service_charge`, `ppn`, `total`, `grand_total`, `total_diskon`, `total_diskon_item`, `total_foc`, `tip` float, `stat` smallint, `pos_status` bit |
| `trx_penjualan_det` | 871.247 | `kd_penjualan` varchar(20), `no_urut` int, `kd_brg` varchar(20), `nm_brg` varchar(50), `kd_gudang` varchar(20), `qty_jual`, `harga_jual`, `diskon`, `total` float |
| `trx_opname_h` | 120 | `kd_opname` varchar(20), `kd_opname_awal` varchar(20), `tgl_trx` datetime, `tgl_trx_awal` datetime, `ket` varchar(100), `total_awal`, `total_beli`, `total_opname`, `total_jual` float, `pos_status` bit |
| `trx_opname_det` | 52.285 | `kd_opname` varchar(20), `no_urut` int, `kd_brg` varchar(100), `kd_satuan` varchar(20), `kd_gudang` varchar(50), `qty_awal`, `qty_beli`, `qty_sisa`, `qty_jual` float |
| `trx_jv_h` | 114.588 | `kd_jv` varchar(50), `tgl_trx` datetime, `kd_doc` varchar(50), `ket` varchar(99), `total`, `debet`, `kredit` float, `pos_status` bit |
| `trx_jv_det` | 439.608 | `kd_jv` varchar(50), `nomor` int, `kd_coa` varchar(20), `nm_coa` varchar(100), `debet`, `kredit` float |
| `trx_biaya` | 3.887 | `kd_biaya` varchar(20), `tgl_trx` datetime, `kd_sup` varchar(50), `kd_pembelian` varchar(20), `nilai`, `bayar`, `diskon` float, `stat` bit, `pos_stat` bit |
| `trx_deposit` | 56 | `kd_deposit` varchar(20), `kd_pelunasan_piutang` varchar(20), `no_urut` int, `kd_cus` varchar(50), `deposit_in` float, `kd_penjualan` varchar(50), `remark` varchar(100) |
| `trx_pelunasan_hutang_h` | 4.626 | `kd_pelunasan_hutang` varchar(20), `tgl_pelunasan` datetime, `kas_bank` smallint, `kd_kas_bank` varchar(20), `media_bank` smallint, `media_no` varchar(50), `total_hutang`, `total_bayar`, `total_diskon`, `total_sisa` float, `pos_status` bit |
| `trx_pelunasan_hutang_det` | 26.578 | `kd_pelunasan_hutang` varchar(20), `kd_pembelian` varchar(20), `kd_sup` varchar(50), `amount`, `bayar`, `diskon`, `sisa` float |
| `trx_pelunasan_piutang_h` | 15.723 | `kd_pelunasan_piutang` varchar(20), `tgl_pelunasan` datetime, `kas_bank` smallint, `kd_kas_bank` varchar(20), `media_bank` smallint, `media_no` varchar(50), `total_piutang`, `total_bayar`, `total_diskon`, `total_deposit`, `disc_rate`, `other_income`, `total_after_disc_rate` float, `pos_status` bit |
| `trx_pelunasan_piutang_det` | 57.685 | `kd_pelunasan_piutang` varchar(20), `no_urut` int, `kd_penjualan` varchar(20), `kd_cus` varchar(50), `amount`, `bayar`, `diskon`, `deposit` float |

### Saldo akuntansi

| Tabel | Baris | Kolom |
|---|---:|---|
| `tbl_master_gl` | 1.583 | `kd_coa` varchar(50), `tahun` int, `nm_coa` varchar(100), `golongan` varchar(50), `detail` bit, `open_balance` float, `saldo01`–`saldo13` float |
| `temp_master_gl` | 94 | `nomor` int, `kd_coa` varchar(20), `nm_coa` varchar(100), `golongan` varchar(50), `detail` bit, `data_bulanan`, `data_bulanan_prev`, `data_tahunan` float |

## Ekspor dan impor data

Karena ekstensi `sqlsrv`/`pdo_sqlsrv` tidak terpasang di PHP, data legacy diekspor dulu ke CSV lewat .NET SqlClient:

1. Set environment variable `LEGACY_DB_HOST`, `LEGACY_DB_PORT`, `LEGACY_DB_DATABASE`, `LEGACY_DB_USERNAME`, `LEGACY_DB_PASSWORD` (jangan ditulis ke repo). Gunakan akun SQL Server read-only khusus migrasi.
2. Jalankan `powershell -ExecutionPolicy Bypass -File scripts/legacy-export.ps1`. Hasil CSV masuk ke `storage/app/legacy-export` (diabaikan git), NULL ditulis sebagai `\N`, boolean `0`/`1`, tanggal `yyyy-MM-dd HH:mm:ss`.
3. Muat CSV ke tabel cermin: `php artisan legacy:sync` atau `php artisan legacy:sync --tables=ms_satuan,ms_gudang,...`. Tabel di luar `config/legacy.php` ditolak dan isi tabel cermin diganti utuh per tabel dalam satu transaksi.
4. Impor master ke tabel baru: `php artisan legacy:import-master` (urutannya measurements, warehouses, suppliers, accounts, cashbank_accounts, items).
5. Impor transaksi terpilih: `php artisan legacy:import-transaksi` (jurnal, header penjualan, dan saldo awal stok; lihat bagian Impor transaksi legacy di bawah).

Catatan pemetaan yang ditemukan dari data asli:

- `ms_barang.kd_brg` ternyata berisi nama barang (maksimal 81 karakter), bukan kode pendek, dan jumlahnya unik. Untuk `items.kode` (maksimal 30 karakter), nama dipakai apa adanya bila <= 30 karakter; bila lebih panjang menjadi 21 karakter awal + `-` + 8 karakter SHA-1 dari nama asli. Kode hasil migrasi selalu unik dan dicatat di `legacy_id_maps` bersama nama asli.
- `stat` di legacy: `0`/false berarti aktif, `1`/true berarti nonaktif (contoh `SCOTTI RISOTTO RICE 1 KG` tidak punya pembelian). `NULL` dianggap aktif.
- Satuan item dan `harga_beli_terakhir` diambil dari `trx_pembelian_det` terbaru yang terhubung ke `trx_pembelian_h` (urut `tgl_trx`, `kd_pembelian`, `no_urut`). Bila belum ada pembelian, satuan memakai `config('legacy.default_satuan')` (default `PCS`) dan harga 0.
- Detail pembelian terbaru juga menentukan `id_satuan_beli`/`id_satuan_pakai`; `konversi`, `shelf_life_hari`, dan `kategori` memakai nilai default di `config/legacy.php` karena tidak ada di legacy.
- `ms_setting`, `tbl_master_gl`, `temp_master_gl`, jurnal saldo lama, dan tabel transaksi yang tidak dipilih untuk diimpor tetap tersedia sebagai arsip di tabel cermin.
- Semua pemetaan `legacy_table + legacy_key -> new_table + new_id` disimpan di `legacy_id_maps` sehingga impor ulang memperbarui baris yang sama, bukan membuat duplikat. Baris legacy tanpa nama valid (misalnya satu supplier kosong) dilewati dan dihitung. Jurnal dan penjualan dengan total nol dicatat dengan `new_table = SKIP_TOTAL_NOL`; impor ulang melewati baris yang sudah dipetakan.

## Pemetaan ke tabel baru

| Legacy | Tabel baru | Catatan pemetaan |
|---|---|---|
| `ms_barang` | `items` | `kode` ← `kd_brg`, `nama` ← `nm_brg1`, `kategori` ← `tipe_brg`/`group_brg`, `stok_min` ← `stock_min`, `aktif` ← `stat`. `satuan_beli`/`satuan_pakai`/`konversi`/`shelf_life_hari` perlu nilai awal; `harga_beli_terakhir` dari `trx_pembelian_det.harga_beli` terbaru. |
| `ms_satuan` | `measurements` | `kode` ← `kd_satuan`, `nama` ← `nm_satuan`, `simbol` ← `kd_satuan`; tautkan `items.id_satuan_beli`/`id_satuan_pakai`. |
| `ms_supplier` | `suppliers` | `nama` ← `nm_sup`, `kontak` gabungan kontak/telepon/email, `alamat` ← `add_sup`, `termin_hari` default 0. Kode legacy disimpan untuk pemetaan relasi transaksi. |
| `ms_gudang` | `warehouses` | `nama` ← `nm_gudang`, `tipe` perlu pemetaan (misal chiller/freezer/dry). |
| `ms_coa` + `tbl_master_gl` | `accounts` (`accounts.kode` ← `kd_coa`, `nama` ← `nm_coa`, `tipe`/`saldo_normal` dari `golongan`) | `temp_master_gl` hanya untuk laporan saldo lama. |
| `ms_kas_bank` | `cashbank_accounts` | `nama` ← `nm_kas_bank`, akun lewat `kd_coa`; `tipe` dari `tipe_kas_bank`. |
| `ms_setting` | Arsip | Akun default lama tidak diimpor ke `journal_mappings`; mapping jurnal baru disiapkan `JournalMappingSeeder`. Kolom nama pengguna lama tidak dipakai untuk autentikasi. |
| `trx_pembelian_h`/`_det` | Arsip (2A) | Belum diimpor ke PO/penerimaan. Detail pembelian terbaru tetap dipakai untuk `items.satuan_beli`, `satuan_pakai`, dan `harga_beli_terakhir`. |
| `trx_penjualan_h`/`_det` | `sales` (3A) | Hanya header yang diimpor (57.757 baris, `no_sale = kd_penjualan`, `status = SELESAI`, `pb1 = ppn`, `total = grand_total`, `subtotal = grand_total - ppn`). `metode_bayar` dipetakan dari `kd_bank`: prefix `QR` → `QRIS`, mengandung `CASH`/`TUNAI` → `TUNAI`, lainnya → `KARTU`, kosong → `TUNAI` default. Detail penjualan tetap arsip. |
| `trx_jv_h`/`_det` | `journals`/`journal_lines` (1A) | 113.652 jurnal diimpor dalam periode 2016-01 s.d. 2026-12; periode sebelum Des 2026 berstatus `TUTUP`, Des 2026 `BUKA`. Jurnal total nol dilewati (`SKIP_TOTAL_NOL`). `sumber = OTOMATIS` untuk prefix `JVA`, selain itu `MANUAL`; `ref_tipe = MIGRASI_LEGACY`, `ref_id = 0`, `id_user` dari `config('legacy.import_user_id')`. |
| `trx_opname_h`/`_det` | `opening_stock` (4A/2A) | 120 opname bulanan lama tetap arsip. Hanya opname terakhir `OP/2026/11/00001` (30 November 2026) yang dijadikan saldo awal stok per gudang/item: PO `SA-PO-{kd_gudang}`, GR `SA-GR-{kd_gudang}`, batch, saldo, dan mutasi `SALDO_AWAL`. `qty_sisa` di legacy adalah **nilai persediaan (rupiah)**, bukan qty fisik; nilainya dikonversi ke qty dengan harga beli item (fallback ke riwayat pembelian non-nol; bila tidak ada riwayat, diasumsikan 1 unit dengan harga = nilai). |
| `ms_hutang`, `trx_pelunasan_hutang_*`, `trx_biaya` | Arsip (2A) | Pembelian dan pelunasan hutang belum diimpor; tetap tersedia di tabel cermin sampai diputuskan pemetaannya ke `payments`/`goods_receipts`. |
| `ms_piutang`, `trx_pelunasan_piutang_*`, `trx_deposit`, `ms_customer` | Belum ada padanan di skema baru | Simpan sebagai arsip di tabel legacy sampai modul piutang/customer disetujui. |
| `ms_biaya` | Belum ada padanan langsung | Bisa dipetakan ke `accounts` beban / `journal_mappings` biaya nanti. |

## Impor transaksi legacy (24 Desember 2026)

Keputusan pemilik proyek: impor jurnal (1A), pembelian/pelunasan tetap arsip dan saldo awal stok dari opname terakhir (2A), impor header penjualan saja (3A), serta 120 opname lama tetap arsip (4A). Piutang, customer, deposit, biaya, `ms_setting`, `tbl_master_gl`, dan `temp_master_gl` tetap arsip di tabel cermin karena belum ada tabel target.

### Hasil impor lokal

| Bagian | Hasil |
|---|---|
| Periode | 132 periode (2016-01 s.d. 2026-12): 131 periode historis `TUTUP` dan Desember 2026 `BUKA` |
| Jurnal | 113.652 `journals`, 0 gagal, 936 header total nol dilewati (`SKIP_TOTAL_NOL`); seluruh jurnal seimbang |
| Penjualan | 57.757 `sales` (semua `SELESAI`): `TUNAI` 5.882, `KARTU` 49.907, `QRIS` 1.968 |
| Saldo awal stok | 1 supplier `Saldo Awal Legacy`, 5 PO, 5 GR, 322 batch, 322 `stock_balances`, 322 mutasi `SALDO_AWAL`; total qty 1.440,392 dan nilai mutasi 225.456.943,92 |
| Pemetaan | `legacy_id_maps` 176.798 baris; impor ulang idempoten dan tidak membuat duplikat |

### Anomali data yang ditemukan

- **Jurnal total nol:** 936 header dilewati. Tiga di antaranya berisi baris non-nol yang saling meniadakan (`JVA/2026/01/00702`, `JVA/2026/03/00469`, `JVA/2026/11/00248`).
- **Jurnal bertanda negatif:** `JVA/2016/12/00001` (31 Desember 2016) memiliki total header `-771.928.309`, 5 baris debit negatif, 5 baris kredit negatif, dan 2 baris nol. Setelah baris dinegasikan ke sisi lawan (menjadi debit/kredit positif), jurnal seimbang dan berhasil diimpor. Total 54 baris negatif pada jurnal yang berhasil diimpor dinormalisasi (44 + 10 dari jurnal ini); 3 baris negatif lain berada di jurnal total nol yang dilewati. Sebanyak 243 baris nol pada jurnal berhasil dilewati, dan 1 jurnal `JV/2023/10/00122` memerlukan penyesuaian pembulatan 0,01 di sisi debit.
- **Penjualan tanpa metode bayar:** 1.058 header tidak memiliki `kd_bank` sehingga memakai default `TUNAI` dan dicatat sebagai anomali.
- **Penjualan total nol:** 927 header memiliki `grand_total = 0` dan tetap diimpor dengan status `SELESAI`; dicatat sebagai anomali.
- **Harga item nol di saldo awal:** 7 item memiliki `items.harga_beli_terakhir = 0`:
  - `OZE NO YUKIDOKE JUNMAI DAIGINJO YAMADANISHIKI 720 ML` (SAKE, nilai 1.116.000) memakai fallback riwayat pembelian non-nol Rp558.000 → qty 2,000.
  - 6 item tanpa riwayat pembelian sama sekali (semua di WINE: `ANGOSTURA RESERVA RUM`, `GLENKINCHIE 12 YO 70cl`, `HERRADURA ANEJO TEQUILA 75cl`, `HERRADURA REPOSADO 75cl`, `JACK DANIELS SINGLE BARREL 75cl`, `MARTELL CORDON BLUE 70cl`) diasumsikan qty 1 unit dengan harga satuan sebesar nilai opname. Perlu ditinjau pemilik proyek.
- **Pembulatan konversi nilai ke qty:** total nilai opname `225.455.661,00` menjadi total mutasi `225.456.943,92` setelah qty dibulatkan 3 desimal dan dikalikan harga (selisih 1.282,92). Jurnal saldo awal tidak dibuat ulang karena jurnal legacy sudah diimpor.
- **Tidak ada baris gagal** pada impor akhir: 0 jurnal, 0 penjualan, dan 0 baris saldo awal. Konfigurasi batas kedaluwarsa batch saldo awal 30 hari (`saldo_awal_kedaluwarsa_hari`), sehingga batch bertanggal terima 30 November 2026 kedaluwarsa 23 Januari 2027.

## Alur migrasi yang disarankan

1. Salin data dari SQL Server `sisfo_bams` ke tabel cermin di database proyek (bisa lewat `bcp`, SSIS, atau command import bertahap). Validasi jumlah baris per tabel.
2. Konversi tipe `float` legacy ke `decimal` di sisi PHP memakai bcmath (jangan langsung casting float untuk nilai uang).
3. Import master data lebih dulu: `measurements`, `warehouses`, `suppliers`, `accounts`, `cashbank_accounts`, `items`, lalu simpan tabel pemetaan kode lama ke id baru.
4. Import transaksi setelah keputusan batch/tanggal kedaluwarsa, menu historis, dan periode akuntansi ditetapkan.
5. Untuk data yang belum punya padanan (customer, piutang, biaya), biarkan di tabel legacy sebagai arsip.

## Catatan risiko

- Legacy menyimpan uang dan qty sebagai `float`; pembulatan bisa berbeda dengan skema baru `DECIMAL`.
- Tidak ada batch, tanggal kedaluwarsa, FEFO, transfer, waste, PO header/detail terpisah di legacy.
- Tidak ada tabel user/role di `sisfo_bams`; autentikasi baru tetap memakai tabel `users` dan Spatie permission.
- Password `sa` legacy ada di dalam exe; segera ganti/rotasi dan gunakan akun read-only khusus migrasi.
