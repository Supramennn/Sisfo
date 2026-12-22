# DESIGN.md: SI Inventory dan Akuntansi SENJU Omakase

Versi 1.0 | Desember 2026

Dokumen ini menetapkan **tampilan, perilaku layar, arsitektur, dan skema data**. Kebutuhan ada di `PRD.md`, aturan kerja agent di `AGENTS.md`. Teks yang tampil ke pengguna memakai bahasa Indonesia.

## Bagian A. Sistem desain visual

### A1. Prinsip

1. **Cepat dipakai di lokasi kerja.** Layar Inventory dirancang tablet-first: target sentuh besar, sedikit langkah, tidak perlu mengetik bila bisa memilih.
2. **Peringatan terlihat sebelum terlambat.** Kedaluwarsa, stok minimum, dan selisih memakai warna status yang konsisten.
3. **Angka mudah dibaca.** Tabel padat tetapi rapi, angka rata kanan, satuan selalu tampil.
4. **Tenang dan fungsional.** Latar terang, satu warna aksen, tanpa dekorasi yang tidak membawa informasi.

### A2. Palet warna (token Tailwind)

| Token | Hex | Pemakaian |
|---|---|---|
| `ink` | `#1F2A44` | Sidebar, judul, tombol sekunder gelap |
| `text` | `#2B3245` | Teks utama |
| `muted` | `#5A6378` | Teks pendukung, label |
| `surface` | `#FFFFFF` | Latar halaman dan kartu |
| `surface-alt` | `#EEF1F6` | Latar panel, baris tabel selang-seling, header tabel |
| `border` | `#C9D1DC` | Garis dan batas input |
| `accent` | `#C8372D` | Tombol utama, tautan aktif, penanda penting |
| `info` | `#3A6EA5` | Informasi, status DIKIRIM |
| `success` | `#4F8A5B` | Berhasil, status SELESAI |
| `warning` | `#C48A1A` | Peringatan ringan (kedaluwarsa < 48 jam) |
| `danger` | `#B3261E` | Error, kedaluwarsa < 24 jam, stok habis |

Aturan kontras: teks isi minimal rasio 4,5:1. Status tidak hanya dibedakan dengan warna, selalu disertai teks atau ikon.

Konfigurasi `tailwind.config.js` memetakan token di atas ke `theme.extend.colors`.

### A3. Tipografi

- Font: sistem sans (`ui-sans-serif, system-ui, "Segoe UI", Roboto, Arial`). Tanpa font eksternal agar cepat.
- Skala: judul halaman 24px/semibold, judul bagian 18px/semibold, isi 16px (tablet) dan 14px (tabel padat di PC), label 13px, keterangan 12px.
- Angka di tabel memakai `font-variant-numeric: tabular-nums` dan rata kanan.

### A4. Jarak, bentuk, bayangan

- Kelipatan 4px. Padding kartu 16-24px, jarak antar-bagian 24px.
- Radius: input dan tombol 6px, kartu 12px.
- Bayangan hanya pada kartu melayang dan dialog (`shadow-sm`), selebihnya batas 1px `border`.

### A5. Komponen

| Komponen | Spesifikasi |
|---|---|
| Tombol utama | Latar `accent`, teks putih, tinggi 40px (tablet 48px), satu per area aksi |
| Tombol sekunder | Garis `ink`, teks `ink`, latar putih |
| Tombol bahaya | Latar `danger`, hanya untuk tolak, batalkan, hapus draf |
| Input | Tinggi 40px (tablet 48px), label di atas, pesan galat di bawah dengan warna `danger` |
| Pilihan | Dropdown dengan pencarian untuk item, supplier, warehouse |
| Tabel | Header `surface-alt`, baris 44px, angka rata kanan, aksi baris di kolom terakhir, paginasi 25 baris |
| Kartu KPI | Judul kecil `muted`, angka 24px semibold, tren opsional |
| Lencana status | Pil kecil bertepi bulat: DRAFT abu, DIKIRIM `info`, SEBAGIAN `warning`, SELESAI `success`, BATAL `danger` |
| Lencana kedaluwarsa | Merah "x jam" bila < 24 jam, kuning bila < 48 jam, tanpa lencana bila lebih |
| Banner peringatan | Latar tint `warning` atau `danger`, ikon, kalimat tindakan, diletakkan di atas isi form |
| Dialog konfirmasi | Untuk aksi tidak dapat dibatalkan (posting, tolak, tutup periode), menyebut dampaknya |
| Toast | Berhasil 4 detik, galat tetap sampai ditutup |

### A6. Pola tampilan

- **Kerangka:** sidebar kiri `ink` (menu sesuai peran), topbar berisi nama pengguna, peran, dan keluar. Pada lebar < 1024px sidebar menjadi menu laci.
- **Menu per peran:** hanya modul yang boleh diakses yang tampil. Kebijakan server tetap menolak akses di luar peran.
- **Keadaan kosong:** ikon sederhana, satu kalimat penjelasan, satu tombol aksi.
- **Memuat:** kerangka abu (skeleton) untuk tabel, spinner kecil di tombol saat menyimpan, tombol dinonaktifkan agar tidak ganda.
- **Galat:** pesan menyebut penyebab dan tindakan, contoh "Stok Chiller Seafood tidak cukup. Tersedia 1,5 kg."

### A7. Format data

| Data | Format |
|---|---|
| Rupiah | `Rp27.880.000` (titik ribuan, tanpa desimal pada tampilan, simpan 2 desimal) |
| Kuantitas | Koma desimal, maksimal 3 angka, satuan dibelakang: `1,250 kg`, `25 g` |
| Tanggal | `16 Des 2026`, tanggal dan jam `16 Des 2026 14:30` (zona WIB) |
| Persen | `70%`, `2,5%` |
| Kode dokumen | `PO-0012`, `GR-0007`, `TRF-0003`, `SO-0101`, `JU-0420` (prefix + nomor urut per tahun) |

### A8. Aksesibilitas dan responsif

- Target sentuh minimal 44px. Fokus keyboard terlihat (cincin `accent`). Label terhubung ke input.
- Breakpoint: `sm` 640, `md` 768, `lg` 1024, `xl` 1280. Layar Inventory dan Sales dioptimalkan 768-1024 (tablet).
- Tabel lebar pada tablet boleh menggulir horizontal, kolom kunci (item, qty) tetap terlihat.

## Bagian B. Spesifikasi layar

Setiap layar mengikuti pola A6. FR mengacu ke `PRD.md`.

| ID | Layar | Pengguna | Elemen utama dan perilaku | FR |
|---|---|---|---|---|
| UI-00 | Login | Semua | Nama pengguna, kata sandi, tombol Masuk. Sesi berakhir otomatis bila tidak aktif. Galat umum tanpa menyebut mana yang salah | FR-18 |
| UI-01 | Dashboard | Semua (isi per peran) | Kartu KPI (penjualan, HPP, nilai persediaan), daftar bahan mendekati kedaluwarsa, stok di bawah minimum, PO terbuka, hutang jatuh tempo 7 hari. KPI keuangan hanya untuk Finance dan Manajer Accounting | FR-11 |
| UI-02 | Master item | Inventory | Tabel item, form: kode, nama, kategori, satuan beli, satuan pakai, konversi, shelf life (hari), stok minimum. Validasi konversi > 0 | FR-01 |
| UI-03 | Purchase order | Purchasing | Daftar PO dengan lencana status. Form: supplier, tanggal dibutuhkan, baris item dengan harga acuan terakhir dan indikator naik/turun. Aksi: simpan draf, kirim (mengunci), batalkan | FR-02, 04 |
| UI-04 | Penerimaan barang | Inventory (tablet) | Pilih PO, grid item: qty PO, qty diterima, no. batch, tgl kedaluwarsa, suhu. Banner bila suhu di luar batas atau qty melebihi PO. Aksi: Simpan penerimaan, Tolak item (alasan wajib) | FR-03 |
| UI-05 | Stok | Inventory, Purchasing | Filter warehouse dan kategori. Kolom item, qty, batch, kedaluwarsa dengan lencana, stok minimum. Tab Kartu stok per item | FR-05, 11 |
| UI-06 | Transfer stok | Inventory | Form asal, tujuan, item, qty (stok asal tampil). Penerima membuka dokumen berstatus DIKIRIM, memverifikasi qty, Konfirmasi. Selisih wajib beralasan | FR-07 |
| UI-07 | Waste | Inventory | Form: warehouse, item/batch, qty, jenis, alasan. Menampilkan nilai kerugian | FR-08 |
| UI-08 | Opname | Inventory, Mgr. Accounting | Sesi per warehouse. Input qty fisik per item, selisih dan nilai tampil langsung. Bila di atas toleransi, status MENUNGGU_APPROVAL dan tombol Setujui/Tolak hanya untuk Manajer Accounting | FR-06 |
| UI-09 | Resep dan BOM | Inventory | Menu atau paket, baris bahan: qty bersih, yield %. Menampilkan bahan kotor, biaya per bahan, HPP per porsi (biaya standar) | FR-09, 14 |
| UI-10 | Penjualan | Sales | Grid ubin menu dan paket, keranjang di kanan (qty, subtotal, PB1, total), metode bayar. Banner bila stok bahan kurang. Setelah simpan: bukti dapat dicetak | FR-10 |
| UI-11 | Jurnal dan COA | Finance, Mgr. Accounting | Daftar jurnal (filter periode, sumber OTOMATIS/MANUAL), detail debit-kredit, jurnal penyesuaian manual, COA, periode dan tombol Tutup periode dengan dialog dampak | FR-12, 13, 17 |
| UI-12 | Kas-bank dan hutang | Finance | Daftar hutang menurut jatuh tempo, form pembayaran (akun kas/bank, jumlah), saldo kas-bank | FR-15 |
| UI-13 | Laporan | Finance, Mgr. Accounting | Laba rugi, neraca, kartu stok, HPP per menu. Pilih periode, tombol Ekspor Excel dan PDF. Laporan besar berjalan di queue dan memberi notifikasi saat siap | FR-16 |
| UI-14 | Administrasi | Mgr. Accounting | Pengguna, peran, audit log (hanya baca, filter pengguna, tabel, tanggal) | FR-18, 19 |

Alur penerimaan (UI-04) sebagai acuan: pilih PO → isi qty, batch, kedaluwarsa, suhu per item → periksa banner → Simpan. Maksimal 5 langkah (NFR-06).

## Bagian C. Arsitektur

```
Browser (PC, tablet) --HTTPS--> Nginx + PHP-FPM --> Aplikasi Laravel
Aplikasi: Livewire/Blade -> Service layer -> Eloquent -> MySQL 8
                         \-> Event TransaksiTerposting -> Listener jurnal otomatis
Redis: queue (laporan, ekspor), cache.  Backup: dump harian + binlog -> penyimpanan offsite
```

- Lapisan presentasi hanya validasi input dan tampilan. Aturan bisnis ada di service (`AGENTS.md` bagian 5).
- Transaksi yang mengubah stok memposting stok, jurnal, dan audit dalam satu transaksi basis data (NFR-03).
- Modul: M1 Auth dan audit, M2 Master data, M3 Pembelian, M4 Stok, M5 Resep dan penjualan, M6 Akuntansi, M7 Laporan. Ketergantungan: Pembelian dan Penjualan menggerakkan Stok. Transaksi terposting memicu event, modul Akuntansi membentuk jurnal. Laporan membaca Akuntansi dan Stok.

## Bagian D. Skema data (30 tabel)

Konvensi: PK `BIGINT` auto-increment bernama `id_<tabel singular>`. FK bernama sama dengan PK tabel induk. Uang `DECIMAL(18,2)`, qty `DECIMAL(12,3)`, tanggal `DATE`/`DATETIME`, status dan jenis `VARCHAR` dari enum. Semua tabel punya `created_at` dan `updated_at`. Hapus lunak (`deleted_at`) hanya untuk master data, tidak untuk transaksi.

### D1. Keamanan dan master

| Tabel | Kolom | Catatan |
|---|---|---|
| roles | id_role PK, nama_role | Inventory, Purchasing, Sales, Finance, Manajer Accounting |
| users | id_user PK, id_role FK, nama, username (unik), password_hash, aktif | |
| items | id_item PK, kode (unik), nama, kategori, satuan_beli, satuan_pakai, konversi, shelf_life_hari, stok_min, harga_beli_terakhir, aktif | Konversi = jumlah satuan pakai per satuan beli. Kategori menentukan akun persediaan |
| suppliers | id_supplier PK, nama, kontak, alamat, termin_hari | |
| warehouses | id_warehouse PK, nama, tipe | Tipe: KERING, CHILLER, BAR, KITCHEN |
| audit_logs | id_log PK, id_user FK, tabel, id_record, aksi, nilai_lama (JSON), nilai_baru (JSON), waktu | Hanya tambah, tidak ada ubah atau hapus |

### D2. Pembelian dan penerimaan

| Tabel | Kolom | Catatan |
|---|---|---|
| purchase_orders | id_po PK, no_po (unik), id_supplier FK, id_user FK, tgl_po, tgl_dibutuhkan, status, total | DRAFT, DIKIRIM, SEBAGIAN, SELESAI, BATAL |
| po_items | id_po_item PK, id_po FK, id_item FK, qty, harga, subtotal | |
| goods_receipts | id_gr PK, no_gr (unik), id_po FK, id_warehouse FK, id_user FK, tgl_terima, no_faktur_supplier, suhu_terima, status_bayar | |
| gr_items | id_gr_item PK, id_gr FK, id_item FK, qty_diterima, qty_ditolak, harga_satuan, alasan_tolak | |
| batches | id_batch PK, id_item FK, id_gr_item FK, no_batch, tgl_terima, tgl_kedaluwarsa, qty_awal, harga_satuan | Dasar FEFO dan biaya aktual |

### D3. Stok

| Tabel | Kolom | Catatan |
|---|---|---|
| stock_balances | id_warehouse FK, id_batch FK (PK gabungan), qty | Saldo per batch per warehouse |
| stock_movements | id_mutasi PK, tgl, id_item FK, id_batch FK, id_warehouse FK, tipe_mutasi, qty, nilai, ref_tipe, ref_id | Kartu stok. Tipe: GR, TRF_OUT, TRF_IN, SALE, WASTE, OPNAME_ADJ. Qty bertanda plus atau minus |
| transfers | id_transfer PK, no_transfer, wh_asal FK, wh_tujuan FK, id_user FK, tgl, status | DRAFT, DIKIRIM, SELESAI, BATAL |
| transfer_items | id_trf_item PK, id_transfer FK, id_batch FK, qty_kirim, qty_terima, alasan_selisih (nullable, wajib bila qty_terima < qty_kirim) | |
| wastes | id_waste PK, tgl, id_warehouse FK, id_user FK, catatan | |
| waste_items | id_waste_item PK, id_waste FK, id_batch FK, jenis, qty, nilai | TRIMMING, KEDALUWARSA, RUSAK, KESALAHAN |
| opnames | id_opname PK, tgl, id_warehouse FK, status, id_user FK, id_approver FK | DRAFT, MENUNGGU_APPROVAL, SELESAI |
| opname_items | id_opname_item PK, id_opname FK, id_item FK, qty_sistem, qty_fisik, selisih, nilai_selisih | |

### D4. Resep dan penjualan

| Tabel | Kolom | Catatan |
|---|---|---|
| menus | id_menu PK, nama, jenis, harga_jual, aktif | PAKET, ALA_CARTE, MINUMAN |
| recipes | id_recipe PK, id_menu FK, id_item FK, qty_bersih, yield_persen | Qty dalam satuan pakai |
| sales | id_sale PK, no_sale (unik), tgl, id_user FK, subtotal, pb1, total, metode_bayar, status | |
| sale_items | id_sale_item PK, id_sale FK, id_menu FK, qty, harga, hpp | HPP saat transaksi, tidak dihitung ulang |

### D5. Akuntansi

| Tabel | Kolom | Catatan |
|---|---|---|
| accounts | id_akun PK, kode (unik), nama, tipe, saldo_normal | COA di `PRD.md` bagian 10 |
| periods | id_periode PK, bulan, tahun, status | BUKA, TUTUP. Unik (bulan, tahun) |
| journals | id_jurnal PK, no_jurnal (unik), tgl, id_periode FK, ref_tipe, ref_id, keterangan, sumber, id_user FK | Sumber: OTOMATIS, MANUAL |
| journal_lines | id_line PK, id_jurnal FK, id_akun FK, debit, kredit | Per jurnal, debit = kredit |
| journal_mappings | id_map PK, event, id_akun_debit FK, id_akun_kredit FK | Aturan jurnal otomatis, `PRD.md` bagian 8 |
| cashbank_accounts | id_kasbank PK, id_akun FK, nama, tipe | KAS atau BANK |
| payments | id_bayar PK, id_gr FK, id_kasbank FK, id_user FK, tgl, jumlah | Pembayaran hutang supplier |

### D6. Relasi utama

- `suppliers 1-N purchase_orders 1-N po_items N-1 items`
- `purchase_orders 1-N goods_receipts 1-N gr_items 1-N batches`, `warehouses 1-N goods_receipts`
- `batches 1-N stock_balances N-1 warehouses`, `batches 1-N stock_movements`
- `warehouses 1-N transfers 1-N transfer_items N-1 batches`
- `warehouses 1-N wastes 1-N waste_items N-1 batches`
- `warehouses 1-N opnames 1-N opname_items N-1 items`
- `menus 1-N recipes N-1 items`, `sales 1-N sale_items N-1 menus`
- `periods 1-N journals 1-N journal_lines N-1 accounts`
- `accounts 1-N journal_mappings`, `accounts 1-N cashbank_accounts 1-N payments N-1 goods_receipts`
- `roles 1-N users 1-N audit_logs`

Indeks yang wajib: `batches (id_item, tgl_kedaluwarsa)`, `stock_balances (id_warehouse, id_batch)`, `stock_movements (id_item, tgl)`, `journals (id_periode, tgl)`, `journal_lines (id_jurnal)`.

## Bagian E. Pemeriksaan konsistensi

Sebelum menyatakan desain atau implementasi selesai, pastikan:

- Setiap layar di Bagian B memetakan ke minimal satu FR dan satu use case di `PRD.md`.
- Setiap tabel di Bagian D dipakai oleh minimal satu modul.
- Setiap peristiwa di `PRD.md` bagian 8 punya baris `journal_mappings`.
- Warna status di A5 dipakai sama di semua layar.
