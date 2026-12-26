# Status Proyek SENJU Omakase

Terakhir diperbarui: 26 Desember 2026

## Ringkasan modul

| Modul | Cakupan | Status |
|---|---|---|
| M1 | Auth, peran, audit observer, konfigurasi dasar | Selesai |
| M2 | Master data: item, supplier, lokasi simpan, COA, periode, seeder | Selesai |
| M3 | Purchase order, penerimaan barang, batch, update harga beli terakhir | Selesai |
| M4 | FEFO, stok per batch, kartu stok, transfer, waste, opname, peringatan | Selesai |
| M5 | Resep dan yield, penjualan, HPP | Selesai |
| M6 | Event transaksi terposting, jurnal otomatis, kas bank, hutang, tutup periode | Selesai |
| M7 | Laporan, dashboard akuntansi, ekspor PDF dan Excel | Selesai |

## Yang sudah dikerjakan

### M1 dan M2: fondasi dan master data

- Login, logout, pembatasan percobaan masuk, dan pemeriksaan pengguna aktif.
- Lima peran: Manajer Accounting, Inventory, Purchasing, Sales, Finance.
- `RoleSeeder` memetakan izin per peran sesuai matriks di `DESIGN.md`.
- Audit observer pada model utama dan tabel `audit_logs` yang tidak dapat diubah atau dihapus lewat aplikasi.
- Master data item, supplier, lokasi simpan, COA, dan periode akuntansi.
- Seeder `RoleSeeder`, `CoaSeeder`, `JournalMappingSeeder`, dan `DemoSeeder`.
- Konfigurasi PB1, toleransi opname, ambang peringatan kedaluwarsa, dan batas suhu terima di `config/senju.php`.
- RBAC dua lapis: menu disembunyikan dengan `@can` dan policy menolak di server dengan 403.

### M3: pembelian

- Tabel dan model purchase order, item PO, penerimaan barang, item penerimaan, batch, saldo stok, dan mutasi stok.
- `PurchasingService` untuk pembuatan dan pengiriman PO.
- `ReceivingService` untuk penerimaan barang, pembuatan batch, penambahan saldo, mutasi `GR`, dan pembaruan `items.harga_beli_terakhir`.
- Penolakan qty terima melebihi qty PO dan penolakan transaksi di periode TUTUP.
- Policy dan layar Livewire Purchase Order (`/pembelian/po`) serta Penerimaan Barang (`/pembelian/penerimaan`).

### M4: stok

- Migrasi tabel `transfers`, `transfer_items` (termasuk kolom nullable `alasan_selisih` dengan persetujuan pemilik proyek), `wastes`, `waste_items`, `opnames`, dan `opname_items`.
- Enum `StatusTransfer`, `StatusOpname`, `JenisWaste`, dan perluasan `TipeMutasi`.
- `InventoryService`: alokasi FEFO, stok tersedia, saldo batch, tambah dan kurangi stok, pencatatan mutasi, pemeriksaan periode buka, peringatan kedaluwarsa, dan peringatan stok minimum.
- `TransferService`: draf dengan alokasi FEFO otomatis, pengiriman, konfirmasi qty terima dengan alasan selisih wajib bila kurang, dan pembatalan draf.
- `WasteService`: pencatatan waste beserta nilai kerugian dan mutasi stok keluar.
- `OpnameService`: sesi opname per lokasi, simulasi selisih dan nilai, toleransi 2% dari konfigurasi, auto-posting bila dalam toleransi, menunggu persetujuan Manajer Accounting bila di atas toleransi, serta setujui dan tolak.
- Policy `StockBalancePolicy`, `TransferPolicy`, `WastePolicy`, dan `OpnamePolicy`.
- Layar Livewire dan Blade:
  - Stok per batch dan kartu stok (`/stok`)
  - Transfer stok (`/stok/transfer`)
  - Waste dan trimming (`/stok/waste`)
  - Opname (`/stok/opname`)
- Banner peringatan kedaluwarsa dan stok minimum di layar stok serta dashboard untuk peran yang boleh melihat stok.
- Menu Stok di sidebar sesuai izin peran.
- Komponen Livewire memakai validasi server, `wire:confirm` dengan dampak untuk aksi tidak dapat dibatalkan, lencana status, dan tata letak responsif.

### M5: resep dan penjualan

- Migrasi tabel `menus`, `recipes`, `sales`, dan `sale_items` sesuai `DESIGN.md` D4.
- Enum `JenisMenu`, `StatusSale`, dan `MetodeBayar`; model `Menu`, `Recipe`, `Sale`, dan `SaleItem` terdaftar di audit observer.
- `RecipeService`: CRUD menu, penggantian baris resep dengan validasi qty, yield, bahan unik, dan item aktif; perhitungan bahan kotor dan HPP standar per porsi.
- Biaya standar resep memakai rata-rata tertimbang batch aktif (qty > 0 dan belum kedaluwarsa), fallback ke `items.harga_beli_terakhir`; qty dalam satuan pakai dikonversi ke satuan beli.
- `SalesService`: nomor `SL-####`, perhitungan subtotal/PB1/total dengan bcmath, alokasi FEFO dari Kitchen (PAKET/ALA_CARTE) atau Bar (MINUMAN) melalui konfigurasi `senju.warehouse_penjualan`, mutasi `SALE`, dan penyimpanan HPP aktual di `sale_items`.
- Penjualan dengan stok kurang disimpan berstatus `MENUNGGU_STOK` tanpa memotong stok; Inventory dapat menyetujui (posting FEFO saat stok cukup) atau menolak (`BATAL`). Jejak persetujuan tercatat di `audit_logs`.
- Penolakan transaksi di periode `TUTUP`, batch kedaluwarsa tidak dialokasikan, penjualan terposting tidak dapat dihapus/diubah, dan posting berjalan atomik dalam satu transaksi.
- Ringkasan HPP per periode dan per menu tersedia di `SalesService` sebagai dasar FR-14.
- Policy `MenuPolicy` dan `SalePolicy`; izin seeder diperbarui untuk Inventory dan Sales.
- Layar Livewire:
  - Resep dan BOM (`/resep`) untuk Inventory: kelola menu, baris bahan, qty bersih, yield, pratinjau bahan kotor/biaya/HPP per porsi.
  - Penjualan (`/penjualan`) untuk Sales dan Inventory: grid menu, keranjang, PB1, metode bayar, banner stok kurang, bukti penjualan yang dapat dicetak, serta antrean persetujuan stok untuk Inventory.
- `DemoSeeder` menambahkan contoh menu Omakase Senju, Nigiri Salmon, dan Ocha beserta resepnya.
- Kartu dashboard "Menu aktif" dan "Penjualan hari ini" sesuai izin peran, serta menu Penjualan di sidebar.

### M6: akuntansi

- Migrasi tabel `journals`, `journal_lines`, `cashbank_accounts`, dan `payments` sesuai `DESIGN.md` D5, termasuk indeks wajib `journals (id_periode, tgl)` dan `journal_lines (id_jurnal)`.
- Enum `SumberJurnal` dan `TipeKasBank`; model `Journal`, `JournalLine`, `CashbankAccount`, dan `Payment` dengan relasi ke periode, akun, pengguna, penerimaan barang; seluruh model baru terdaftar di audit observer.
- Event `TransaksiTerposting` dan listener `PostingJurnalListener` yang memanggil `AccountingService::catatJurnalOtomatis` di dalam transaksi yang sama dengan posting stok.
- `AccountingService`:
  - `catatJurnalOtomatis`: membaca akun dari `journal_mappings` berdasarkan event dan konteks, menjumlahkan debit/kredit per akun, menolak jurnal tidak seimbang dan periode TUTUP, membuat nomor `JU-####`.
  - `catatJurnalManual` dan `balikJurnal`: validasi minimal dua baris bermakna, satu baris hanya debit atau kredit, wajib seimbang; jurnal balik memakai `ref_tipe = KOREKSI` dan menolak balik ganda.
  - `catatPembayaran`: menolak kelebihan bayar dan periode tutup, memperbarui `status_bayar` menjadi LUNAS saat sisa hutang nol, lalu membentuk jurnal Hutang Usaha → Kas/Bank.
  - `daftarHutang`, `saldoKasBank`, `buatPeriode`, `ubahStatusPeriode`, dan `dampakTutupPeriode` (jumlah jurnal, total debit, penjualan menunggu stok, transfer belum selesai).
- Integrasi jurnal otomatis pada layanan transaksi:
  - `ReceivingService`: Persediaan sesuai kategori item → Hutang Usaha, agregasi per kategori.
  - `SalesService`: Kas/Bank sesuai metode bayar → Pendapatan dan Hutang PB1, serta HPP → Persediaan per kategori dari biaya batch FEFO.
  - `WasteService`: Biaya Waste dan Susut → Persediaan per kategori.
  - `OpnameService`: Selisih Persediaan ↔ Persediaan per kategori untuk selisih kurang/lebih.
- `JournalMappingSeeder` memuat pemetaan kontekstual (`event:KONTEKS`) untuk kategori item dan tipe kas/bank; `CashbankAccountSeeder` membuat akun Kas dan Bank; `config/senju.php` memetakan metode bayar ke tipe kas/bank.
- Policy `JournalPolicy`, `CashbankAccountPolicy`, dan `PaymentPolicy`; hanya Finance yang dapat mencatat pembayaran hutang, sedangkan Finance dan Manajer Accounting dapat melihat jurnal serta kas-bank.
- Layar Livewire dan Blade:
  - Jurnal (`/akuntansi/jurnal`): filter periode dan sumber, detail debit-kredit, form jurnal penyesuaian manual, dan tombol jurnal balik.
  - Kas-bank dan Hutang (`/akuntansi/kas-bank`): saldo kas-bank, daftar hutang menurut jatuh tempo dengan penanda terlambat, form pembayaran, dan riwayat pembayaran.
  - Dialog dampak tutup periode di halaman COA dan Periode sebelum Manajer Accounting menutup periode.
- Menu Jurnal dan Kas-bank dan Hutang di sidebar sesuai izin peran.

### M7: laporan dan dashboard akuntansi

- `ReportService` (bcmath) untuk:
  - `labaRugi`: saldo akun `PENDAPATAN` dan `BEBAN` dalam periode, total, dan laba/rugi bersih.
  - `neraca`: saldo kumulatif seluruh jurnal sampai akhir periode, baris ekuitas "Laba Berjalan (Belum Ditutup)" agar aset = kewajiban + ekuitas, dan penanda seimbang.
  - `kartuStok`: saldo awal dari mutasi sebelum periode, mutasi berjalan dengan saldo qty/nilai, serta filter lokasi simpan opsional.
  - `hppPerMenu`: agregasi `sale_items` penjualan `SELESAI` per menu (qty, omzet, HPP, margin) dan total, konsisten dengan `SalesService::hppPeriode`.
  - `siapkanEkspor`: menyusun judul, subjudul, heading, baris, dan nama berkas untuk tiap jenis laporan.
- Ekspor laporan:
  - `LaporanExport` (Laravel Excel) dan view `laporan/pdf.blade.php` (DomPDF).
  - Job antrean `GenerateLaporanExport` menyimpan berkas ke disk `senju.laporan_disk` (default `local`) di `laporan/{id_user}/{token}.{ext}`.
  - `LaporanEksporService` menyimpan status proses/siap/gagal dan notifikasi di cache per pengguna (`laporan.notifikasi.{id_user}`, maksimum diatur `senju.laporan_notifikasi_maks`).
  - `LaporanUnduhController` memvalidasi gate laporan, kepemilikan token, status siap, dan keberadaan berkas sebelum mengunduh.
  - Konfigurasi baru `senju.laporan_disk` dan `senju.laporan_notifikasi_maks`.
- `LaporanPolicy` dan gate `lihat-laporan` untuk Finance dan Manajer Accounting pada route, komponen Livewire, unduhan, dan menu sidebar.
- Layar Livewire `/laporan` (`LaporanManager`): tab Laba Rugi, Neraca, Kartu Stok (pilih item dan lokasi simpan opsional), dan HPP per Menu; pilih periode; tombol Ekspor Excel dan PDF; daftar notifikasi unduhan dengan polling saat status masih diproses.
- Dashboard:
  - Ringkasan Akuntansi (pendapatan, beban, laba/rugi periode terkini) untuk peran yang boleh melihat laporan.
  - Bagian "Laporan siap diunduh" berisi tautan unduhan untuk laporan yang sudah selesai diproses.
- `README.md` diperbarui dengan deskripsi proyek, fitur M1–M7, stack, cara menjalankan, test, dan struktur singkat.
- Menu Laporan di sidebar sesuai izin peran.

### Pasca-M7: perbaikan prioritas tinggi tanpa perubahan skema

- Dashboard menampilkan KPI penjualan periode, HPP periode, nilai persediaan, dan hutang jatuh tempo 7 hari untuk peran yang boleh melihat laporan. Peran lain tidak melihat KPI keuangan.
- `ReceivingService` menolak suhu terima di atas `senju.suhu_terima_maks_c` di server. Banner dan teks bantuan di layar penerimaan disesuaikan menjadi penolakan.
- Buka kembali periode memakai dialog dampak, wajib alasan minimal 10 karakter, dan alasannya tercatat di `audit_logs`.
- Script backup `scripts/backup-database.sh` dan runbook `docs/backup-restore.md` ditambahkan.

### Perbaikan login Sales dan lingkungan lokal (23 Desember 2026)

- Login Sales lolos di database bersih; galat berasal dari lingkungan lokal: database MySQL `senju_omakase` masih memakai skema lama (tanpa `users.id_role`, tabel `sales`, dan tabel modul lain), pengguna MySQL `senju` belum ada, `.env` memakai default produksi dengan cookie `Secure`, dan Redis lokal menolak penulisan cache karena gagal menyimpan RDB (`MISCONF`).
- Database lama dibackup ke `storage/app/private/senju_omakase_legacy_backup.sql`, lalu database lokal dibuat ulang lewat `php artisan migrate --seed --force` dan pengguna MySQL `senju` dibuat.
- `.env` lokal disesuaikan untuk pengembangan (`APP_ENV=local`, `APP_DEBUG=true`, `APP_URL=http://127.0.0.1:8000`, `SESSION_SECURE_COOKIE=false`, `CACHE_STORE=database`, `QUEUE_CONNECTION=database`); `SENJU_DEMO_PASSWORD` diisi dan dikutip karena mengandung `#`.
- Test regresi di `AuthTest`: Sales login lewat `POST /login`, membuka dashboard, lalu membuka `/penjualan`.
- `README.md` mendapat bagian pengembangan lokal dan pemeriksaan skema database lama.

### Fitur Purchasing dan Inventory lanjutan (23 Desember 2026)

- Migrasi `2026_12_23_000001_add_purchasing_inventory_features.php`: tabel `measurements`, `purchase_lists`, `purchase_list_items`, kolom `items.id_satuan_beli`/`id_satuan_pakai`, serta `opnames.no_opname` dan `opnames.tgl_posting` (disetujui pemilik proyek, opsi 2.A).
- Model dan seeder baru: `Measurement`, `PurchaseList`, `PurchaseListItem`, `StatusPurchaseList`, `MeasurementSeeder`; model baru terdaftar di `AuditObserver`; `DemoSeeder` menautkan satuan item ke master measurement.
- Purchasing:
  - `PurchaseListService` untuk draft, edit, preview, dan posting purchase list menjadi Purchase Order dalam satu transaksi; list terposting terkunci.
  - `PurchaseReportService` untuk PO Analysis, Report PO, dan Report Purchase Aging (bcmath, bucket umur hutang dari termin supplier).
  - Layar Livewire `PurchaseListManager`, `PoAnalysis`, `PoPosting`, `ReportPo`, dan `ReportPurchaseAging`, lengkap dengan policy/gate dan route baru.
  - `PoPosting` memakai `PurchasingService::kirim` (DRAFT menjadi DIKIRIM) dan hanya untuk Purchasing; laporan pembelian dibatasi untuk Purchasing, Finance, dan Manajer Accounting.
- Inventory:
  - Master Measurement (`MeasurementManager`) dengan validasi server dan penolakan hapus bila masih dipakai item.
  - `OpnamePosting` untuk meninjau serta menyetujui/menolak opname yang menunggu approval; penyelesaian mencatat `tgl_posting`.
  - `StockReportService` dan `OpnameList` menampilkan Opening Qty, Qty In, Qty Stock, dan Qty Out per item/lokasi dari `stock_movements`, plus rincian mutasi (tombol Report).
- Sidebar mengikuti keputusan 3.B: Purchasing hanya menampilkan Supplier, Purchase Order, Purchase List, PO Analysis, PO Posting, Report PO, Report Purchase Aging; Inventory hanya menampilkan Warehouse, Measurement, Inventory, Stock Opname, Stock Opname Posting, Stock Opname List. Route dan fitur lama tetap tersedia untuk peran lain.
- Test baru: `PurchaseListTest` dan `InventoryFeatureTest`; `RbacTest` disesuaikan untuk menu baru dan batas akses laporan keuangan.

### Skema legacy Sisfokom (23 Desember 2026)

- Dokumentasi skema database legacy `sisfo_bams` (SQL Server 2000) ditulis di `docs/legacy-sisfokom-schema.md`: 27 tabel aplikasi, daftar kolom, jumlah baris, rencana pemetaan ke tabel baru, dan alur migrasi.
- Migrasi `2026_12_23_000002_create_legacy_sisfokom_tables.php` menambahkan tabel cermin legacy (`ms_*`, `trx_*`, `tbl_master_gl`, `temp_master_gl`) dengan nama/kolom sama seperti database lama sebagai area staging migrasi. Tabel baru dan fitur yang sudah dikembangkan tidak diubah.
- Test `LegacySchemaTest` memastikan 27 tabel legacy terbentuk, kolom kunci tersedia, dan tabel baru tetap utuh.

### Importer legacy dan migrasi master data (24 Desember 2026)

- `scripts/legacy-export.ps1` mengekspor tabel SQL Server `sisfo_bams` ke CSV UTF-8 di `storage/app/legacy-export` (diabaikan git, NULL ditulis `\N`) memakai .NET SqlClient; kredensial hanya dari env `LEGACY_DB_*`.
- `php artisan legacy:sync` memuat CSV ke tabel cermin dalam transaksi dan mengganti isi lama per tabel; nama tabel divalidasi terhadap whitelist `config/legacy.php`.
- `php artisan legacy:import-master` memetakan master legacy ke `measurements`, `warehouses`, `suppliers`, `accounts`, `cashbank_accounts`, dan `items` dengan bcmath, transaksi tunggal, serta `legacy_id_maps` agar idempoten.
- Aturan pemetaan: `ms_barang.kd_brg` adalah nama barang; kode item dibuat unik maksimal 30 karakter (nama pendek apa adanya, nama panjang 21 karakter + hash SHA-1). `stat` legacy `0`/false berarti aktif, `1`/true nonaktif. Harga dan satuan item diambil dari detail pembelian terbaru.
- `tests/Feature/LegacyImportTest.php` menguji sinkronisasi CSV, whitelist tabel, impor master, pemetaan akun/gudang/kas, kode item panjang, harga beli terakhir, dan impor ulang tanpa duplikat.
- Impor lokal di MySQL berhasil: 64 measurements (60 baru + 4 sudah ada), 7 gudang, 233 supplier (1 baris kosong dilewati), 158 akun COA, 16 kas/bank, dan 3.974 item legacy (total 3.981 item bersama 7 item demo); impor ulang hanya memperbarui baris yang dipetakan.

### Impor transaksi legacy (24 Desember 2026)

- `LegacyTransactionImportService` dan command `php artisan legacy:import-transaksi` mengimpor data sesuai pilihan 1A/2A/3A/4A: jurnal, header penjualan, dan saldo awal stok dari opname terakhir. Pembelian/pelunasan, detail penjualan, opname lama, piutang, customer, deposit, dan biaya tetap arsip.
- Konfigurasi baru di `config/legacy.php`: pengguna impor (default 1), rentang periode 2016-01 s.d. 2026-12, ukuran batch, toleransi pembulatan 0,01, tipe referensi jurnal `MIGRASI_LEGACY`, prefix otomatis `JVA`, pemetaan metode bayar (`QR*` QRIS, `CASH`/`TUNAI` TUNAI, lainnya KARTU, kosong TUNAI), serta parameter saldo awal (supplier, suhu, ref_tipe, kedaluwarsa 30 hari).
- Aturan impor penting:
  - Jurnal: periode 2016-01 s.d. 2026-11 `TUTUP`, Desember 2026 `BUKA`; total nol dilewati dengan peta `SKIP_TOTAL_NOL`; baris negatif dinormalisasi ke sisi lawan; jurnal dengan total header negatif tetap dinormalisasi dari barisnya; selisih pembulatan sampai toleransi disesuaikan pada baris terbesar dan dicatat; jurnal tidak seimbang/periode tutup/akun belum terpetakan gagal dan dicatat.
  - Penjualan: hanya header; `no_sale = kd_penjualan`, `status = SELESAI`, `pb1 = ppn`, `total = grand_total`, `subtotal = grand_total - ppn`; 927 total nol tetap diimpor dan dicatat; 1.058 tanpa `kd_bank` memakai default TUNAI dan dicatat.
  - Saldo awal stok dari `OP/2026/11/00001`: `qty_sisa` legacy adalah nilai persediaan (rupiah), dikonversi memakai harga beli item (fallback riwayat pembelian non-nol; tanpa riwayat menjadi 1 unit dengan harga = nilai). Membuat supplier `Saldo Awal Legacy`, PO/GR per gudang, batch (kedaluwarsa 30 hari sejak impor), saldo, dan mutasi `SALDO_AWAL` dalam satu transaksi; gagal di tengah menggulung seluruh dokumen.
- Hasil impor lokal: 132 periode (131 `TUTUP`, Des 2026 `BUKA`), 113.652 jurnal (438.379 baris; 0 gagal; seluruhnya seimbang), 57.757 penjualan (TUNAI 5.882, KARTU 49.907, QRIS 1.968), 1 supplier saldo awal, 5 PO, 5 GR, 322 batch, 322 saldo, 322 mutasi (`qty` 1.440,392; nilai 225.456.943,92), `legacy_id_maps` 176.798.
- Anomali yang ditemukan dan dilaporkan command:
  - 936 jurnal total nol dilewati; 3 di antaranya berisi baris non-nol saling meniadakan (`JVA/2026/01/00702`, `JVA/2026/03/00469`, `JVA/2026/11/00248`).
  - `JVA/2016/12/00001` (31 Des 2016) total header -771.928.309 terdiri dari 5 baris debit negatif, 5 baris kredit negatif, dan 2 baris nol; setelah normalisasi tanda menjadi positif dan seimbang, berhasil diimpor. Total 54 baris negatif pada jurnal terimpor dinormalisasi, 243 baris nol dilewati, dan 1 penyesuaian pembulatan 0,01 pada `JV/2023/10/00122`.
  - 1.058 penjualan tanpa `kd_bank` memakai default TUNAI; 927 penjualan bertotal nol tetap diimpor.
  - 7 item berharga beli terakhir nol: OZE NO YUKIDOKE JUNMAI DAIGINJO YAMADANISHIKI 720 ML (SAKE) memakai fallback Rp558.000 (qty 2); 6 item WINE tanpa riwayat pembelian diasumsikan 1 unit dengan harga = nilai opname. Perlu ditinjau pemilik proyek.
  - Selisih pembulatan konversi nilai ke qty: total nilai opname 225.455.661,00 menjadi nilai mutasi 225.456.943,92 (selisih 1.282,92); tidak dibuat jurnal saldo awal baru karena jurnal legacy sudah diimpor.
- Test `tests/Feature/LegacyTransactionImportTest.php` (9 test) mencakup periode, jurnal seimbang/negatif/total negatif/pembulatan/total nol/idempoten, penolakan jurnal tidak seimbang/periode tutup/akun belum terpetakan, pemetaan penjualan, saldo awal beserta fallback harga dan anomali, rollback total dokumen saldo awal, pengguna impor tidak valid, dan penundaan saat periode opname tutup.
- Dokumentasi skema dan hasil migrasi diperbarui di `docs/legacy-sisfokom-schema.md`.

### Profil dan ganti kata sandi mandiri (25 Desember 2026)

- Halaman `/profil` (`App\Livewire\Profil\ProfilManager`) tersedia untuk semua peran dan menampilkan nama, nama pengguna, peran, status, serta formulir ganti kata sandi.
- `AuthService::ubahKataSandi` memeriksa kata sandi saat ini lewat `Hash::check`, lalu menyimpan hash baru dalam `DB::transaction()`. `password_hash` tetap tidak masuk ke `audit_logs`.
- Validasi server: kata sandi saat ini wajib, kata sandi baru mengikuti `Password::defaults()` (minimal 10 karakter, huruf besar/kecil, angka), konfirmasi harus cocok, dan kata sandi baru harus berbeda dari kata sandi saat ini.
- Tautan Profil ditambahkan di sidebar dan blok nama pengguna di header.
- Test `tests/Feature/ProfilTest.php` (7 test) mencakup akses semua peran, redirect tamu, tautan navigasi, perubahan kata sandi, penolakan kata sandi salah/lemah/sama/konfirmasi beda, dan audit log bebas hash.

### Koreksi penjualan: void penuh dan retur sebagian (25 Desember 2026)

- Skema baru (disetujui pemilik proyek, keputusan 1B/2A/3A/4A): tabel `sale_returns` dan `sale_return_items`; enum `JenisKoreksiSale` (`VOID`, `RETUR`) dan `TipeMutasi::SALE_RETURN`; model `SaleReturn` dan `SaleReturnItem` tidak dapat diubah/dihapus dan terdaftar di audit observer.
- `SalesService::voidPenuh` dan `returSebagian` (lewat `catatKoreksi`) mencatat dokumen koreksi bertanggal hari ini dalam satu transaksi atomik; dokumen penjualan asli dan `sale_items` tidak diubah.
- Stok dipulihkan ke batch asal dengan memutar ulang mutasi `SALE` asli per item dan resep; qty retur kumulatif per item dibatasi qty terjual, void hanya boleh sebelum ada retur, dan setelah void tidak ada koreksi lagi.
- Jurnal balik `SALE_RETURN` memakai pemetaan `retur_penjualan_pendapatan`, `retur_penjualan_pb1`, dan `retur_hpp_penjualan` per kategori (tanpa akun hardcode), wajib seimbang, dan mengikuti periode tanggal koreksi.
- Hak koreksi: Sales hanya untuk transaksi tanggal hari ini; Manajer Accounting dapat mengoreksi tanggal lama. Keduanya dicek di `SalePolicy::koreksi` dan `SalesService::pastikanKoreksi`.
- Laporan dan dashboard menghitung koreksi secara neto berdasarkan tanggal koreksi: `SalesService::hppPeriode`, `totalPenjualanPeriode`, `hppPerMenu`, `ReportService::hppPerMenu`, dan laba rugi lewat akun jurnal.
- Layar `/penjualan/koreksi` (`App\Livewire\Penjualan\KoreksiPenjualan`, policy `SaleReturnPolicy`): daftar penjualan selesai, sisa qty per item, void penuh atau retur sebagian dengan alasan wajib, riwayat koreksi; Sales tidak melihat HPP/biaya.
- Test `tests/Feature/KoreksiPenjualanTest.php` (10 test, 238 assertion) mencakup void penuh, retur bertahap lintas batch, penolakan retur berlebih/void setelah retur/alasan kosong/status belum selesai, RBAC dan periode, multi-kategori, rollback gagal posting, data legacy tanpa item/mutasi, serta layar Livewire.

### Rekomendasi lanjutan: persetujuan penerimaan, jurnal penutup, bukti, notifikasi, CI (26 Desember 2026)

- Persetujuan qty terima melebihi sisa PO (1A): migrasi `2026_12_26_000001_add_receipt_approval_columns.php` menambah kolom persetujuan pada `goods_receipts`. `ReceivingService::simpanPenerimaan` menyimpan penerimaan yang melebihi sisa PO dengan status `MENUNGGU_APPROVAL` tanpa mengubah stok, batch, jurnal, harga beli terakhir, maupun status PO. Persetujuan Manajer Accounting memposting penerimaan; penolakan wajib alasan dan tidak mengubah data.
- Jurnal penutup dan jurnal balik periode (2A): `AccountingService` membuat jurnal penutup otomatis yang seimbang (saldo laba rugi ke Laba Ditahan lewat `journal_mappings`) saat periode ditutup, serta jurnal balik otomatis dengan alasan wajib saat dibuka kembali. Hanya Manajer Accounting yang dapat menutup/membuka periode. Laporan laba rugi mengecualikan jurnal penutup/balik, sedangkan neraca memasukkannya.
- Bukti penerimaan privat (3A): migrasi `2026_12_26_000002_add_evidence_columns_to_goods_receipts.php`, `ReceiptEvidenceService`, `GoodsReceiptEvidenceController`, route `pembelian.penerimaan.bukti`, dan policy `lihatBukti`/`unggahBukti`/`hapusBukti`. Satu berkas opsional per penerimaan (PDF/JPG/PNG, maks 5 MB) disimpan di disk privat; unggah/hapus hanya Inventory, lihat/unduh untuk Inventory, Purchasing, Finance, dan Manajer Accounting.
- Notifikasi dalam aplikasi (4A): migrasi `2026_12_26_000003_create_notifications_table.php`, kelas `NotifikasiSistem`, `NotifikasiService`, dan command terjadwal `senju:notifikasi-peringatan` (per jam, tanpa tumpang tindih). Notifikasi persetujuan penerimaan/opname dikirim ke Manajer Accounting aktif, penjualan `MENUNGGU_STOK` ke Inventory aktif, peringatan kedaluwarsa/stok minimum harian ke Inventory dan Purchasing, serta laporan siap/gagal ke pemilik ekspor tanpa menghapus notifikasi cache. Komponen `NotifikasiBell` di header menampilkan jumlah belum dibaca, daftar, tandai baca/semua, dan navigasi; akses data dibatasi per pengguna.
- CI (5A): `.github/workflows/ci.yml` menjalankan `php artisan test`, `./vendor/bin/pint --test`, dan `npm run build` pada setiap push dan pull request dengan layanan MySQL 8 dan Redis 7.

## Verifikasi terakhir

- `php artisan test --compact`: 197 passed, 2153 assertions (26 Desember 2026), termasuk `GoodsReceiptTest`, `CoaPeriodTest`, `KoreksiPenjualanTest`, `ProfilTest`, dan `NotifikasiTest`.
  - M7: `LaporanTest` 7 (laba rugi, neraca seimbang, kartu stok berjalan, HPP per menu, RBAC, ekspor Excel/PDF + unduhan, antrean); `RbacTest` diperbarui untuk `/laporan` dan menu Laporan.
  - Pasca-M7: test KPI dashboard di `LaporanTest`, test penolakan suhu terima di `GoodsReceiptTest`, test dialog dan alasan buka kembali periode di `CoaPeriodTest`, test login Sales di `AuthTest`.
  - Rekomendasi 1A–4A: test persetujuan penerimaan/bukti di `GoodsReceiptTest`, jurnal penutup/balik di `CoaPeriodTest`, dan notifikasi serta isolasi pengguna di `NotifikasiTest`.
- `./vendor/bin/pint --test`: passed.
- `npm run build`: sukses.
- Seeder diuji idempoten lewat `SeederTest` (3 menu, 7 baris resep, 5 pengguna, 2 akun kas/bank).
- Verifikasi ulang 22 Desember 2026: seluruh test, Pint, dan build hijau. Bila `vendor` belum memuat `maatwebsite/excel`, jalankan `composer install` (paket ada di `composer.json` dan `composer.lock`).

## Cara menjalankan

```bash
composer install
cp .env.example .env && php artisan key:generate
php artisan migrate --seed
npm install && npm run dev
php artisan serve
php artisan queue:work
php artisan schedule:work   # notifikasi peringatan stok terjadwal
php artisan test
./vendor/bin/pint
```

## Catatan dan keputusan

- Akun persediaan mengikuti kategori item (`SEAFOOD` 1-1300, `KERING` 1-1310, `MINUMAN` 1-1320) sehingga transfer item yang sama antar-warehouse tidak mengubah akun persediaan dan tidak membentuk jurnal (skema belum memiliki pemetaan warehouse ke akun). Mapping `transfer_persediaan` tetap disediakan sebagai data.
- Pemetaan metode bayar ke tipe kas/bank diatur di `config/senju.php` (`TUNAI` → `KAS`, `KARTU`/`QRIS` → `BANK`). Perhitungan saldo dan hutang selalu memakai bcmath.
- `journals`, `journal_lines`, dan `payments` yang sudah diposting tidak dapat diubah atau dihapus; koreksi hanya melalui jurnal balik.
- Penjualan memotong stok dari lokasi sesuai jenis menu (`config/senju.php`: `warehouse_penjualan`), yaitu Kitchen untuk paket/a la carte dan Bar untuk minuman.
- HPP standar resep memakai presisi penuh saat dihitung, tampilan qty dibulatkan maksimal 3 desimal dan rupiah dibulatkan ke rupiah penuh sesuai `DESIGN.md` A7.
- Test lokal default memakai SQLite in-memory; CI menjalankan test pada MySQL 8 dan Redis; lingkungan lokal memakai MySQL `senju_omakase` dan cache/queue database; target produksi tetap MySQL 8 dan Redis.
- Stok tidak pernah dibuat negatif. Selisih opname di atas toleransi tidak mengubah stok sampai disetujui Manajer Accounting.
- Transaksi terposting tidak dapat dihapus. Koreksi dilakukan lewat dokumen atau jurnal balik.
- Neraca menghitung seluruh saldo kumulatif sampai akhir periode; laba/rugi periode yang belum ditutup disajikan sebagai baris "Laba Berjalan (Belum Ditutup)" di ekuitas agar persamaan akuntansi tetap seimbang. Periode yang sudah ditutup memindahkan laba rugi ke Laba Ditahan lewat jurnal penutup otomatis.
- Penerimaan melebihi sisa PO berstatus `MENUNGGU_APPROVAL` sampai disetujui Manajer Accounting; bukti penerimaan disimpan di disk privat (`senju.bukti_penerimaan_disk`) dengan batas ukuran dan tipe di `config/senju.php`.
- Notifikasi dalam aplikasi disimpan di tabel `notifications` dan dibatasi per pengguna. Peringatan kedaluwarsa/stok minimum membutuhkan scheduler berjalan (`php artisan schedule:work` atau cron `schedule:run`).
- Laporan HPP per menu memakai HPP aktual tersimpan di `sale_items` dari alokasi FEFO, sehingga totalnya sama dengan `SalesService::hppPeriode` dan beban HPP di jurnal.
- Ekspor laporan tidak menambah tabel baru: metadata notifikasi disimpan di cache dan berkas disimpan di disk lokal. Worker queue (`php artisan queue:work`) diperlukan untuk memproses ekspor pada konfigurasi non-sync.
- Paket `barryvdh/laravel-dompdf` dan `maatwebsite/excel` ditambahkan sesuai stack proposal untuk ekspor PDF/Excel.
- Suhu terima di atas `senju.suhu_terima_maks_c` ditolak di server, bukan hanya diberi banner, untuk menjaga keamanan pangan.
- Pembukaan kembali periode wajib alasan dan tercatat di `audit_logs`; belum ada pembatasan berjenjang atau persetujuan ganda.
- Backup database memakai script `scripts/backup-database.sh` dan prosedur di `docs/backup-restore.md`; cron dan penyimpanan offsite tetap disiapkan saat deployment.
- Koreksi penjualan memakai dokumen `sale_returns`/`sale_return_items` terpisah, bukan mengubah penjualan asli. Stok kembali ke batch asal lewat mutasi `SALE_RETURN`; jurnal balik dan laporan neto memakai tanggal koreksi. Sales hanya boleh mengoreksi transaksi hari yang sama, Manajer Accounting untuk tanggal lama.

## Langkah berikutnya

1. Modul M1–M7 selesai. Tidak ada modul berikutnya dalam ruang lingkup `PRD.md`.
2. Rekomendasi yang disetujui pemilik proyek (1A persetujuan qty terima melebihi PO, 2A jurnal penutup/balik otomatis, 3A bukti penerimaan privat, 4A notifikasi dalam aplikasi, 5A CI MySQL 8 + Redis) sudah dikerjakan.
3. Sisa saran menengah/rendah di `SARAN_PENGEMBANGAN.md` yang membutuhkan keputusan klien atau perubahan skema (retur supplier, pembatalan pembayaran, impor Excel, dll.) belum dikerjakan.
