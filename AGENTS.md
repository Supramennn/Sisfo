# AGENTS.md

Instruksi untuk AI coding agent (opencode, Claude Code, dan sejenisnya) yang membangun **Sistem Informasi Inventory dan Akuntansi SENJU Omakase**. Baca file ini penuh sebelum menulis kode. Dokumen pendukung: `PRD.md` (apa yang dibangun) dan `DESIGN.md` (tampilan dan skema data). Bila ketiganya bertentangan dengan permintaan di chat, tanya dulu.

## 1. Cara bekerja dengan pemilik proyek

Pemilik proyek (Noval) mahasiswa Teknik Informatika yang ingin **paham**, bukan sekadar mendapat kode jadi.

- Sebelum mengerjakan modul atau langkah besar, jelaskan **kenapa** dalam 2-4 kalimat (masalah apa yang diselesaikan), baru **bagaimana**.
- Kerjakan dalam langkah kecil. Satu modul dipecah per tabel, service, test, lalu layar. Berhenti dan ringkas setelah tiap langkah selesai.
- Bila instruksi kurang jelas atau ada beberapa pilihan masuk akal, **tanya dulu**. Jangan menebak.
- Setelah selesai, tulis ringkasan: file yang berubah, alasan keputusan penting, dan cara menjalankan test.
- Komunikasi dengan pemilik proyek memakai bahasa Indonesia santai, singkat, padat. Komentar kode dan pesan commit: lihat bagian 5.
- Jangan mengganti stack, struktur ERD, atau aturan di dokumen ini tanpa persetujuan eksplisit.

## 2. Konteks proyek

- Klien (simulasi): SENJU Omakase, restoran omakase, satu outlet.
- Masalah inti: selisih stok, harga beli tidak update, laporan lambat, tidak ada transfer stok, waste tak tercatat, tanpa jejak audit.
- Bahan utama seafood dengan umur simpan 1-3 hari, sehingga **FEFO**, **batch**, dan **tanggal kedaluwarsa** adalah inti sistem.
- Setiap transaksi stok harus otomatis membentuk jurnal akuntansi.

## 3. Stack (tetap, sesuai proposal)

| Lapisan | Pilihan |
|---|---|
| Bahasa dan framework | PHP 8.3, Laravel 11 |
| Antarmuka | Blade, Livewire 3, Tailwind CSS |
| Basis data | MySQL 8 (InnoDB) |
| Queue dan cache | Redis |
| Laporan | DomPDF (PDF), Laravel Excel (xlsx) |
| RBAC | spatie/laravel-permission |
| Test | Pest |
| Format kode | Laravel Pint |

Konfirmasi versi yang terpasang (`php -v`, `composer show laravel/framework`) sebelum memakai sintaks versi tertentu. Jangan menambah dependency baru tanpa alasan tertulis dan persetujuan.

## 4. Perintah

```bash
composer install
cp .env.example .env && php artisan key:generate
php artisan migrate --seed        # roles, COA, journal_mappings, data contoh
npm install && npm run dev
php artisan serve
php artisan queue:work            # untuk laporan dan ekspor
php artisan test                  # Pest
./vendor/bin/pint                 # format kode
```

Jalankan `php artisan test` dan `./vendor/bin/pint` sebelum menyatakan pekerjaan selesai.

## 5. Struktur dan konvensi

```
app/
  Models/                   # satu model per tabel di DESIGN.md
  Services/                 # aturan bisnis: InventoryService, PurchasingService,
                            #   SalesService, AccountingService, ReportService
  Events/TransaksiTerposting.php
  Listeners/PostingJurnalListener.php
  Observers/AuditObserver.php
  Policies/                 # satu policy per modul
  Livewire/{Pembelian,Stok,Penjualan,Akuntansi,Laporan,Admin}/
database/
  migrations/               # urut sesuai ketergantungan FK
  seeders/                  # RoleSeeder, CoaSeeder, JournalMappingSeeder, DemoSeeder
tests/{Unit,Feature}/
```

- **Controller dan komponen Livewire tipis.** Aturan bisnis (FEFO, valuasi, jurnal) hanya di `Services/`.
- Nama tabel dan kolom: Inggris snake_case sesuai `DESIGN.md` (contoh `goods_receipts`, `id_batch`). Teks yang tampil ke pengguna: Indonesia.
- Nilai status dan jenis memakai PHP backed enum, disimpan sebagai string.
- Komentar kode ringkas, menjelaskan **kenapa**, bukan mengulang apa yang kode lakukan. Pesan commit format `tipe(modul): ringkasan`, contoh `feat(stok): alokasi FEFO`.
- Satu branch per modul (`feat/m3-pembelian`), merge setelah test hijau.

## 6. Aturan wajib (jangan dilanggar)

1. **Atomik.** Posting stok, jurnal, dan audit berada dalam satu `DB::transaction()`. Gagal di mana pun berarti rollback total.
2. **Uang dan kuantitas bukan float.** Uang `DECIMAL(18,2)`, qty `DECIMAL(12,3)`. Hitung di PHP dengan `bcmath` atau string desimal, jangan `float`.
3. **FEFO.** Alokasi stok `ORDER BY tgl_kedaluwarsa ASC, tgl_terima ASC`, hanya batch dengan `qty > 0` dan belum kedaluwarsa. Stok tidak cukup berarti tolak atau minta persetujuan, jangan menjadikan stok negatif.
4. **Jurnal harus seimbang.** Periksa total debit = total kredit sebelum commit, jika tidak: exception dan rollback.
5. **Aturan jurnal dari data.** Akun debit dan kredit dibaca dari `journal_mappings`. Dilarang meng-hardcode kode akun di service.
6. **Tidak ada hapus untuk transaksi terposting.** Koreksi lewat dokumen atau jurnal balik. Tabel `audit_logs` tidak punya jalur hapus atau ubah dari aplikasi.
7. **Periode tertutup terkunci.** Tolak transaksi bertanggal periode dengan status TUTUP.
8. **Harga beli terakhir** (`items.harga_beli_terakhir`) diperbarui saat penerimaan disimpan, bukan saat PO dibuat.
9. **HPP aktual** di jurnal memakai biaya batch yang dialokasikan FEFO. Biaya standar di layar resep memakai rata-rata tertimbang batch aktif.
10. **Hak akses di dua lapis:** menu disembunyikan per peran dan policy menolak di server (403). Sales dan Inventory tidak boleh melihat data keuangan.
11. **Selisih opname di atas toleransi** (config `senju.opname_tolerance`, default 2%) berstatus MENUNGGU_APPROVAL, hanya Manajer Accounting yang dapat menyetujui.
12. **Konfigurasi, bukan angka ajaib.** PB1 (10%), toleransi opname, batas peringatan kedaluwarsa (24 dan 48 jam), batas suhu terima ditempatkan di `config/senju.php`.
13. Validasi semua input di sisi server (Form Request atau rule Livewire). Jangan percaya data dari klien.
14. Jangan menulis rahasia (kunci, kata sandi) ke repositori. Pakai `.env`.

## 7. Urutan pengerjaan

Kerjakan berurutan. Jangan melompat ke modul berikut sebelum test modul sebelumnya hijau.

1. **M1 dan M2:** auth, peran, audit observer, master data (items, suppliers, warehouses, accounts, periods), seeder.
2. **M3:** PO, penerimaan, batch, update harga terakhir.
3. **M4:** `InventoryService` (FEFO), transfer, waste, opname, peringatan.
4. **M5:** resep dan yield, penjualan, HPP.
5. **M6:** event `TransaksiTerposting`, listener jurnal otomatis, kas-bank, hutang, closing periode.
6. **M7:** laporan (laba rugi, neraca, kartu stok), dashboard, ekspor.

Pemetaan FR ke modul ada di `PRD.md` bagian 7 dan 9.

## 8. Test yang wajib ada

Tulis test sebelum atau bersama implementasi. Minimal skenario berikut harus punya test otomatis:

| Skenario | Hasil yang diharapkan |
|---|---|
| Dua batch salmon kedaluwarsa 25 dan 27 Nov, keluarkan 3 kg | Diambil dari batch 25 Nov dulu |
| Penerimaan harga Rp400.000, harga lama Rp380.000 | `harga_beli_terakhir` menjadi 400.000 |
| Qty diterima melebihi qty PO | Ditolak atau butuh persetujuan |
| Penerimaan Rp4.000.000 | Dr Persediaan, Cr Hutang Usaha, seimbang |
| Penjualan Rp1.000.000 dengan PB1 10% | Dr Kas 1.100.000, Cr Pendapatan 1.000.000, Cr Hutang PB1 100.000 |
| Nigiri salmon neta 25 g, yield 70%, Rp400.000 per kg | HPP sekitar Rp14.286 per potong |
| Transfer melebihi stok asal | Ditolak, stok tersedia ditampilkan |
| Opname selisih 1% dan 5% | 1% auto-posting, 5% menunggu approval |
| Batch kedaluwarsa dipakai penjualan | Tidak dapat dialokasikan |
| Input transaksi di periode tertutup | Ditolak |
| Sales membuka menu jurnal | 403 |
| Hapus penerimaan yang sudah terjurnal | Ditolak |
| Ubah harga beli item | `audit_logs` memuat pengguna, waktu, nilai lama dan baru |
| Gagal di tengah posting penjualan | Stok, jurnal, dan audit sama sekali tidak berubah |

Gunakan factory dan data omakase yang realistis (salmon, tuna, hamachi, ikura; beberapa supplier dan batch).

## 9. Definisi selesai (per modul)

- Migrasi, model, service, policy, dan layar sudah ada.
- Test modul hijau dan `php artisan test` seluruhnya hijau.
- `./vendor/bin/pint` bersih.
- Aturan wajib bagian 6 diperiksa untuk kode baru.
- Ringkasan perubahan dan alasan keputusan sudah ditulis untuk pemilik proyek.

## 10. Jangan lakukan

- Mengubah skema (`DESIGN.md` bagian skema data) tanpa menjelaskan alasannya dan meminta persetujuan.
- Memakai `float` untuk uang atau qty, atau stok negatif.
- Menghapus (`delete`) transaksi, jurnal, atau audit log.
- Menaruh aturan bisnis di Blade, controller, atau JavaScript.
- Mengatur akun jurnal secara hardcode.
- Menambah fitur di luar ruang lingkup (`PRD.md` bagian 5), misalnya reservasi, payroll, integrasi EDC.
- Menulis data nyata klien atau rahasia ke repositori.

<!-- antislop:start -->
## antislop
For UI, copy, people, mobile layout, or code comments work, read `antislop.md` (core) and then the skill for the task:
- UI / visual: `skills/antislop-ui/SKILL.md`
- Copy & text: `skills/antislop-copywriting/SKILL.md`
- People: `skills/antislop-human/SKILL.md`
- Mobile / responsive: `skills/antislop-layoutmobile/SKILL.md`
- Code comments: `skills/antislop-code/SKILL.md`
Before starting, follow the core's "Two Usage Modes" section in strict order: explicit session instruction first, then global preference, then ask. A session instruction always wins. For a resolved mode, say `antislop active: <mode> (session override).` or `antislop active: <mode> (global preference).` once before presenting findings or making edits, using the actual mode and source. Acknowledging the user's request without naming the source does not replace this notice.
Only an explicit choice of antislop during or after selects a session mode. A request to review, audit, or avoid file edits does not select a mode; read the global preference in that case. Another skill's mode does not select antislop's mode.
If the mode is unresolved, ask during/after and end the response; wait for the answer before any UI review, planning, or concept. For read-only tasks, put the active-mode notice only at the start of the final answer, never in progress messages. For editing tasks, announce before the first edit and omit it from the final answer.
To update antislop later: download `antislop.md` again, or run `npx antislop-ai --update` if it was installed as skill folders.
<!-- antislop:end -->
