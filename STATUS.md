# Status Proyek SENJU Omakase

Terakhir diperbarui: 22 Desember 2026

## Ringkasan modul

| Modul | Cakupan | Status |
|---|---|---|
| M1 | Auth, peran, audit observer, konfigurasi dasar | Selesai |
| M2 | Master data: item, supplier, lokasi simpan, COA, periode, seeder | Selesai |
| M3 | Purchase order, penerimaan barang, batch, update harga beli terakhir | Selesai |
| M4 | FEFO, stok per batch, kartu stok, transfer, waste, opname, peringatan | Selesai |
| M5 | Resep dan yield, penjualan, HPP | Selesai |
| M6 | Event transaksi terposting, jurnal otomatis, kas bank, hutang, tutup periode | Belum mulai |
| M7 | Laporan, dashboard akuntansi, ekspor PDF dan Excel | Belum mulai |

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

## Verifikasi terakhir

- `php artisan test --compact`: 112 passed, 943 assertions.
  - M5: `ResepTest` 5, `PenjualanTest` 8; `RbacTest` dan `SeederTest` diperbarui.
- `./vendor/bin/pint --test`: passed.
- `npm run build`: sukses.
- Seeder diuji idempoten lewat `SeederTest` (3 menu, 7 baris resep, 5 pengguna).

## Cara menjalankan

```bash
composer install
cp .env.example .env && php artisan key:generate
php artisan migrate --seed
npm install && npm run dev
php artisan serve
php artisan queue:work
php artisan test
./vendor/bin/pint
```

## Catatan dan keputusan

- Jurnal otomatis untuk transaksi M3, M4, dan M5 belum dibuat karena menunggu event `TransaksiTerposting` di M6. Mapping jurnal sudah tersedia di seeder dan service tidak meng-hardcode kode akun.
- Penjualan memotong stok dari lokasi sesuai jenis menu (`config/senju.php`: `warehouse_penjualan`), yaitu Kitchen untuk paket/a la carte dan Bar untuk minuman.
- HPP standar resep memakai presisi penuh saat dihitung, tampilan qty dibulatkan maksimal 3 desimal dan rupiah dibulatkan ke rupiah penuh sesuai `DESIGN.md` A7.
- Verifikasi lokal memakai SQLite. Target produksi tetap MySQL 8 dan Redis.
- Stok tidak pernah dibuat negatif. Selisih opname di atas toleransi tidak mengubah stok sampai disetujui Manajer Accounting.
- Transaksi terposting tidak dapat dihapus. Koreksi dilakukan lewat dokumen atau jurnal balik.

## Langkah berikutnya

1. M6: event `TransaksiTerposting`, listener jurnal otomatis, kas bank, hutang, dan closing periode.
2. M7: laporan laba rugi, neraca, kartu stok, dashboard, dan ekspor.
