# Saran Pengembangan Aplikasi SENJU Omakase

Tanggal: 22 Desember 2026

Dasar penilaian: `PRD.md`, `DESIGN.md`, `STATUS.md`, dan kode aplikasi. Modul M1 sampai M7 sudah selesai dan seluruh test hijau. Dokumen ini memisahkan temuan yang belum sesuai dengan PRD/DESIGN dari saran pengembangan lanjutan.

Status 26 Desember 2026: temuan nomor 1 (persetujuan penerimaan melebihi sisa PO), 2, 3 (jurnal penutup dan jurnal balik otomatis), 4, dan 5 sudah dikerjakan; temuan nomor 7 sudah tersedia script dan runbook, tinggal dipasang cron dan penyimpanan offsite saat deployment; halaman profil, ganti kata sandi mandiri, koreksi penjualan (void penuh/retur sebagian), bukti penerimaan privat, notifikasi dalam aplikasi, dan pipeline CI MySQL 8 + Redis sudah dikerjakan; retur supplier, pembatalan pembayaran, dan pengiriman notifikasi lewat email/WhatsApp masih terpisah. Sisanya belum dikerjakan.

## 1. Kesenjangan terhadap PRD dan DESIGN

| No | Temuan | Bukti di kode/dokumen | Saran | Prioritas |
|---|---|---|---|---|
| 1 | Qty terima melebihi sisa PO langsung ditolak, belum ada alur persetujuan seperti FR-03 ("butuh persetujuan") | `ReceivingService::simpanPenerimaan` melempar `DomainException`; `GoodsReceiptManager` hanya menampilkan banner peringatan | Sepakati dulu dengan klien: tolak permanen atau buat status `MENUNGGU_APPROVAL` dengan persetujuan Purchasing/Manajer Accounting. Butuh perubahan skema | Tinggi |
| 2 | Dashboard belum memuat semua KPI di UI-01 | `Dashboard::kartu` belum menampilkan nilai persediaan, HPP, nominal penjualan (baru jumlah transaksi), dan hutang jatuh tempo 7 hari | Tambah kartu/ringkasan dari `ReportService` dan `AccountingService::daftarHutang`, hanya untuk peran yang berhak | Tinggi |
| 3 | Belum ada jurnal penutup periode | `STATUS.md` mencatat laba berjalan disajikan sebagai "Laba Berjalan (Belum Ditutup)" di ekuitas | Tambahkan opsi jurnal penutup laba rugi ke Laba Ditahan (3-2000) saat tutup periode, plus jurnal balik saat periode dibuka kembali | Tinggi |
| 4 | Periode tutup dapat dibuka kembali tanpa alasan wajib atau persetujuan tambahan | `AccountPeriodManager::ubahStatusPeriode` langsung membalik status BUKA/TUTUP | Wajibkan alasan, tampilkan dampak, dan batasi izin pembukaan kembali (misalnya hanya Manajer Accounting dengan konfirmasi ganda) | Tinggi |
| 5 | Batas suhu terima hanya menjadi banner, tidak dicek di server | `config('senju.suhu_terima_maks_c')` dipakai di `GoodsReceiptManager::suhuMelebihiBatas`, tetapi `ReceivingService` menerima suhu berapa pun | Tegaskan kebijakan: tolak atau minta alasan/persetujuan bila di atas batas. Validasi di service dan tambah test (AGENTS bagian 6 aturan 13) | Tinggi |
| 6 | Belum ada impor data awal dan master | PRD bagian 14 menyebut mitigasi "Template impor, validasi, opname awal", tetapi belum ada fitur impor | Buat impor Excel untuk item, supplier, warehouse, COA, dan saldo awal dengan mode pratinjau dan validasi baris | Sedang |
| 7 | Belum ada artefak backup dan pemulihan (NFR-05) | Tidak ada script backup, cron, atau runbook; `routes/console.php` belum punya jadwal | Sediakan script `mysqldump` harian dan arsip binlog, cron offsite, serta prosedur uji restore berkala | Tinggi |
| 8 | Sesi berakhir otomatis baru mengandalkan konfigurasi bawaan | `config/session.php` memakai `SESSION_LIFETIME` 120 menit, belum ada uji atau peringatan idle | Tetapkan nilai produksi di `.env`, pertimbangkan middleware idle timeout dan peringatan sebelum keluar, lalu tambah test | Sedang |
| 9 | Belum ada bukti uji kinerja NFR-01 | Test saat ini memakai SQLite dan belum ada uji beban 10 pengguna bersamaan | Ukur waktu respons halaman dan simpan transaksi pada data mendekati volume nyata, perbaiki query yang lambat | Sedang |
| 10 | Berkas ekspor laporan menumpuk | `LaporanEksporService` membatasi jumlah notifikasi di cache, tetapi berkas di disk `laporan/{id_user}/` tidak pernah dihapus dan belum ada scheduler | Tambahkan perintah artisan pembersih berkas dan notifikasi lama, jadwalkan harian | Rendah |
| 11 | Dokumentasi stack tidak sinkron dengan versi terpasang | `AGENTS.md` menyebut Laravel 11, `composer.json` memakai `laravel/framework ^13.0` dan terpasang 13.48.0; lingkungan saat ini PHP 8.5 | Samakan dokumen dan versi yang dipakai, atau pin ulang ke stack proposal sebelum sidang/deploy | Rendah |

## 2. Saran Fungsional Jangka Pendek

### Akun dan keamanan
- ~~Halaman profil dan ganti kata sandi sendiri untuk semua peran.~~ Sudah tersedia di `/profil` untuk semua peran dengan verifikasi kata sandi saat ini.
- Kebijakan kata sandi dan opsi reset oleh admin dengan paksa keluar semua sesi pengguna.
- Opsional: autentikasi dua faktor untuk peran Finance dan Manajer Accounting.

### Koreksi dan pembatalan transaksi
- ~~Dokumen retur penjualan atau void penjualan dengan alasan.~~ Sudah tersedia di `/penjualan/koreksi` (void penuh/retur sebagian, stok balik ke batch asal, jurnal balik otomatis, laporan neto, audit).
- Retur barang ke supplier untuk barang yang sudah diterima, bukan hanya qty ditolak saat penerimaan.
- Pembatalan atau koreksi transfer, waste, dan pembayaran yang sudah terposting lewat dokumen balik yang otomatis membuat jurnal balik dan mengubah status terkait.
- Sinkronisasi jurnal balik manual terhadap `payments` dan `status_bayar` agar pembayaran yang dikoreksi tidak menyisakan status lunas palsu.

### Bukti dan notifikasi
- ~~Unggah foto atau scan faktur supplier dan bukti penerimaan pada dokumen penerimaan.~~ Sudah tersedia satu berkas bukti opsional per penerimaan (PDF/JPG/PNG, maks 5 MB) di disk privat.
- ~~Notifikasi kedaluwarsa, stok di bawah minimum, persetujuan opname/penjualan tertunda, dan ekspor laporan siap. Bisa bertahap: notifikasi dalam aplikasi, lalu email atau WhatsApp.~~ Notifikasi dalam aplikasi sudah tersedia (termasuk persetujuan penerimaan melebihi sisa PO); email/WhatsApp belum.
- Antrean tindak lanjut batch mendekati kedaluwarsa dengan tombol cepat "catat waste" dari daftar peringatan.

### Gudang dan pembelian
- Permintaan transfer dari Kitchen/Bar ke Inventory, bukan hanya transfer yang dibuat Inventory.
- Filter rentang tanggal pada kartu stok di layar stok.
- Riwayat harga per supplier dan item, serta perbandingan harga antar-PO.
- Purchase request sebelum PO untuk kebutuhan harian.
- Alasan wajib tersimpan di dokumen penerimaan bila suhu di atas batas atau qty melebihi sisa PO.

### Resep dan penjualan
- Versioning resep dengan tanggal berlaku agar HPP historis mudah ditelusuri dan perubahan resep tidak menimpa versi lama.
- Simulasi dampak perubahan harga bahan atau yield terhadap HPP dan margin menu.
- Rekap penjualan per metode bayar dan per menu untuk periode tertentu.

### Laporan tambahan
- Neraca saldo dan buku besar per akun.
- Laporan arus kas sederhana.
- Aging hutang usaha dan jadwal jatuh tempo.
- Perbandingan laba rugi antar-periode.
- Ekspor daftar transaksi (PO, penerimaan, penjualan, waste, transfer) untuk audit lapangan.

## 3. Saran Teknis dan Operasional

### Pengujian dan CI
- ~~Pipeline CI (misalnya GitHub Actions) yang menjalankan `php artisan test`, `./vendor/bin/pint --test`, dan `npm run build` di setiap push.~~ Sudah tersedia di `.github/workflows/ci.yml`.
- ~~Test integrasi pada MySQL 8, bukan hanya SQLite, untuk memastikan tipe `DECIMAL`, indeks, dan constraint berjalan sama dengan produksi.~~ CI menjalankan seluruh test pada MySQL 8 dengan cache Redis.
- Static analysis (Larastan/PHPStan) dan laporan coverage.
- Smoke test browser untuk alur utama: login, terima barang, jual, jurnal, laporan.
- Test konkurensi untuk alokasi FEFO dan pembayaran bersamaan.

### Deployment
- Konfigurasi produksi yang terdokumentasi: Nginx, PHP-FPM, Redis, MySQL, HTTPS, cookie aman, dan `.env` produksi.
- Supervisor atau systemd untuk `php artisan queue:work`, cron untuk scheduler dan backup.
- Daftar periksa rilis: migrasi, seeder role/COA/mapping, build aset, uji restore.

### Observability
- Peringatan untuk job gagal di `failed_jobs` dan antrean yang menumpuk.
- Health check endpoint untuk aplikasi, database, Redis, dan disk.
- Log terstruktur dan opsi pelacakan error (misalnya Sentry).

### Kinerja dan data
- Uji beban NFR-01 dan audit query lambat pada laporan serta dashboard.
- Jadwal pembersihan berkas ekspor dan cache notifikasi lama.
- Rekonsiliasi berkala nilai persediaan di stok dengan saldo akun persediaan dan jurnal.

## 4. Di Luar Ruang Lingkup Saat Ini (Roadmap Lanjutan)

Sesuai PRD bagian 5, item berikut tidak masuk lingkup sekarang tetapi layak dipertimbangkan setelah sistem stabil:

- Integrasi EDC/POS dan QRIS.
- Barcode, scanner, dan printer label batch.
- e-Faktur dan pajak lanjutan.
- Multi-outlet dan multi-mata uang.
- Aplikasi mobile native atau PWA dengan mode offline untuk tablet area kerja.
- Reservasi dan CRM.
- Payroll.
- Integrasi sensor suhu perangkat keras.

## 5. Urutan Prioritas yang Disarankan

1. **Prioritas tinggi:** keputusan alur qty lebih PO, validasi suhu di server, kelengkapan KPI dashboard, jurnal penutup dan kontrol buka periode, backup serta prosedur restore.
2. **Prioritas menengah:** ganti kata sandi mandiri, koreksi dan retur transaksi, unggah bukti faktur, notifikasi, impor master dan saldo awal, CI dan test MySQL.
3. **Prioritas rendah:** laporan tambahan, versioning resep, pembersihan ekspor otomatis, observability lanjutan.
4. **Roadmap:** integrasi POS, barcode, e-Faktur, multi-outlet, dan fitur di luar PRD.

Catatan: saran yang mengubah skema data (nomor 1, 3, 6, dan beberapa saran fungsional) perlu persetujuan pemilik proyek sesuai `AGENTS.md` bagian 10 sebelum diimplementasikan.
