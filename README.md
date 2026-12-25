# Sistem Informasi Inventory dan Akuntansi SENJU Omakase

Aplikasi web satu outlet untuk **SENJU Omakase**, restoran omakase di Jakarta Pusat. Aplikasi mencatat pembelian bahan baku per batch, mengelola stok dengan FEFO, mencatat transfer, waste, opname, resep dan penjualan, lalu membentuk jurnal akuntansi otomatis dari setiap transaksi. Laporan keuangan dan kartu stok dapat ditinjau per periode serta diekspor ke Excel dan PDF.

## Latar belakang

Bahan utama restoran omakase seperti salmon, tuna, hamachi, dan ikura memiliki umur simpan hanya 1–3 hari. Karena itu sistem dibangun di sekitar **batch**, **tanggal kedaluwarsa**, dan **FEFO** (First Expired First Out). Setiap pergerakan stok otomatis membentuk jurnal yang seimbang sehingga laporan laba rugi, neraca, dan HPP dapat disusun cepat tanpa rekonsiliasi manual.

## Fitur utama

| Modul | Cakupan |
|---|---|
| M1–M2 Fondasi dan master data | Login, 5 peran (Manajer Accounting, Inventory, Purchasing, Sales, Finance), RBAC dua lapis, audit trail, profil dan ganti kata sandi mandiri, master item, supplier, lokasi simpan, COA, dan periode |
| M3 Pembelian | Purchase order, penerimaan barang per batch, validasi qty terima, pembaruan harga beli terakhir |
| M4 Stok | Stok real-time per batch dan lokasi, alokasi FEFO, transfer antar-lokasi, waste dan trimming, opname dengan toleransi dan persetujuan, peringatan kedaluwarsa dan stok minimum |
| M5 Resep dan penjualan | Resep menu dengan yield, HPP standar dari rata-rata tertimbang batch aktif, penjualan dengan PB1, pemotongan stok FEFO, persetujuan stok kurang, HPP aktual per item penjualan |
| M6 Akuntansi | Event `TransaksiTerposting` dan listener jurnal otomatis, jurnal manual dan jurnal balik, kas-bank dan pembayaran hutang supplier, tutup periode dengan dialog dampak |
| M7 Laporan | Laba rugi, neraca seimbang, kartu stok berjalan per periode dan lokasi, HPP per menu, ringkasan akuntansi di dashboard, ekspor Excel dan PDF melalui queue beserta notifikasi unduhan |

## Aturan penting yang diterapkan

- Posting stok, jurnal, dan audit berjalan atomik dalam satu `DB::transaction()`.
- Perhitungan uang dan kuantitas memakai `bcmath`/string desimal, bukan `float`.
- Akun jurnal dibaca dari tabel `journal_mappings`, bukan di-hardcode di service.
- Jurnal wajib seimbang; transaksi terposting tidak dapat dihapus atau diubah, koreksi melalui jurnal balik.
- Transaksi bertanggal periode `TUTUP` ditolak. Stok tidak pernah dibuat negatif.
- Hak akses diterapkan dua lapis: menu disembunyikan dengan `@can` dan policy menolak di server dengan 403.
- Konfigurasi bisnis (PB1, toleransi opname, ambang kedaluwarsa, suhu terima, lokasi penjualan, pemetaan kas-bank, disk ekspor laporan) berada di `config/senju.php`.

## Stack

| Lapisan | Teknologi |
|---|---|
| Bahasa dan framework | PHP 8.3+, Laravel (`composer.json` memakai `^13.0`) |
| Antarmuka | Blade, Livewire 3, Tailwind CSS |
| Basis data | MySQL 8 (target produksi), SQLite in-memory untuk test |
| Queue dan cache | Redis (target produksi), database/sync untuk pengembangan dan test |
| Laporan | DomPDF (`barryvdh/laravel-dompdf`), Laravel Excel (`maatwebsite/excel`) |
| RBAC | `spatie/laravel-permission` |
| Test dan format | Pest, Laravel Pint |

## Persyaratan

- PHP 8.3 atau lebih baru dengan ekstensi `bcmath`, `pdo_mysql`/`pdo_sqlite`, `mbstring`, `zip`, `gd`, `xml`
- Composer
- Node.js dan npm
- MySQL 8 dan Redis (untuk mendekati konfigurasi produksi)

## Cara menjalankan

```bash
composer install
cp .env.example .env
php artisan key:generate
```

Sesuaikan koneksi database dan Redis di `.env`, lalu jalankan migrasi dan seeder:

```bash
php artisan migrate --seed
npm install
npm run build
php artisan serve
```

Jalankan worker queue di terminal terpisah. Worker ini diperlukan untuk memproses ekspor laporan Excel/PDF yang berjalan di latar belakang:

```bash
php artisan queue:work
```

Seeder `DemoSeeder` membuat data awal dan akun demo dengan kata sandi yang diambil dari variabel lingkungan `SENJU_DEMO_PASSWORD` di `.env`. Jangan menuliskan kata sandi ke repositori.

### Pengembangan lokal

`.env.example` memakai default produksi (HTTPS dan Redis). Untuk menjalankan di komputer lokal tanpa HTTPS atau Redis, ubah `.env`:

```dotenv
APP_ENV=local
APP_DEBUG=true
APP_URL=http://127.0.0.1:8000
SESSION_SECURE_COOKIE=false
CACHE_STORE=database
QUEUE_CONNECTION=database
```

Pastikan database dan pengguna MySQL di `.env` sudah ada, lalu jalankan `php artisan migrate --seed --force`. Isi `SENJU_DEMO_PASSWORD` dengan kata sandi demo pilihan Anda; bungkus dengan tanda kutip bila mengandung `#` karena karakter itu dianggap komentar di `.env`. Bila database lokal masih memakai skema lama (misalnya belum ada tabel `sales` atau kolom `users.id_role`), backup dulu, lalu jalankan `php artisan migrate:fresh --seed --force`. Bila memakai Redis untuk cache, pastikan Redis dapat menulis RDB; galat `MISCONF Redis ... unable to persist to disk` berarti cache Redis belum siap.

## Pengujian dan format kode

```bash
php artisan test --compact
./vendor/bin/pint --test
npm run build
```

## Struktur singkat

```
app/
  Enums/                    # status dan jenis transaksi
  Events/                   # TransaksiTerposting
  Listeners/                # PostingJurnalListener
  Services/                 # PurchasingService, ReceivingService, InventoryService,
                            # TransferService, WasteService, OpnameService,
                            # RecipeService, SalesService, AccountingService,
                            # ReportService, LaporanEksporService
  Jobs/                     # GenerateLaporanExport (queue ekspor laporan)
  Exports/                  # LaporanExport (Excel)
  Policies/                 # RBAC per modul
  Livewire/                 # layar per modul
resources/views/            # Blade dan template PDF laporan
database/migrations/        # skema basis data
database/seeders/           # role, COA, mapping jurnal, kas-bank, data demo
tests/Feature/              # test fitur per modul
```

Laporan yang sudah diekspor disimpan di disk `local` (dapat diubah lewat `SENJU_LAPORAN_DISK`) dan notifikasinya disimpan di cache. Setelah siap, laporan dapat diunduh dari halaman Laporan atau dashboard.

## Backup dan pemulihan

Script backup harian ada di `scripts/backup-database.sh`, dengan panduan cron, binary log, offsite, dan uji restore di `docs/backup-restore.md`.
