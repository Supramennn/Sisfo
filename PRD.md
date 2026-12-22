# PRD: Sistem Informasi Inventory dan Akuntansi SENJU Omakase

Versi 1.0 | Desember 2026 | Pemilik: Noval Suprayoga

Dokumen ini adalah sumber kebenaran untuk **apa** yang dibangun. Untuk **bagaimana** agent bekerja lihat `AGENTS.md`. Untuk tampilan dan skema data lihat `DESIGN.md`. Tanda **(asumsi)** berarti angka belum divalidasi dengan klien dan boleh diubah.

## 1. Ringkasan produk

Aplikasi web satu outlet untuk SENJU Omakase (restoran omakase, Mall Plaza Indonesia, Jakarta Pusat). Aplikasi mencatat setiap pergerakan bahan baku saat terjadi (penerimaan PO per batch, transfer antar-warehouse, waste, opname, penjualan yang memotong stok sesuai resep) dan otomatis membentuk jurnal, sehingga HPP, laba rugi, dan neraca tersedia tanpa rekap manual.

**Kenapa dibutuhkan:** bahan utama seafood berumur simpan 1-3 hari, harga beli berubah tiap pengiriman, bobot bersih jauh di bawah bobot beli (yield), dan bahan tersebar di beberapa lokasi simpan. Pencatatan manual di Excel membuat kesalahan langsung menjadi kerugian.

## 2. Masalah yang diselesaikan

| ID | Masalah | Dampak |
|---|---|---|
| M-01 | Selisih stok catatan vs fisik | Bahan hilang tanpa jejak, pembelian berlebih |
| M-02 | Harga beli tidak ter-update | HPP per paket omakase dan margin salah |
| M-03 | Laporan lambat | Keputusan terlambat (asumsi: sekitar 5 hari kerja) |
| M-04 | Tidak ada transfer antar-warehouse | Stok tiap lokasi tidak akurat |
| M-05 | Waste dan trimming tidak tercatat | Biaya susut tidak masuk HPP |
| M-06 | Excel mudah diubah, tanpa jejak audit | Selisih sulit ditelusuri |

## 3. Tujuan dan indikator keberhasilan

| ID | Tujuan | Indikator (asumsi) | Masalah |
|---|---|---|---|
| T-01 | Stok akurat per warehouse dan batch | Selisih opname ≤ 2% nilai persediaan | M-01 |
| T-02 | Harga beli terakhir dan nilai persediaan ter-update otomatis | 100% penerimaan memperbarui harga | M-02 |
| T-03 | Mutasi antar-warehouse terdokumentasi | 100% perpindahan lewat dokumen transfer | M-04 |
| T-04 | Waste, trimming, HPP per menu tercatat | Waste punya jenis dan alasan, HPP per paket tersedia | M-05, M-02 |
| T-05 | Jurnal otomatis dari transaksi | Jurnal manual hanya untuk penyesuaian | M-03, M-06 |
| T-06 | Laporan keuangan cepat | Laba rugi dan neraca ≤ H+1 setelah tutup periode | M-03 |

## 4. Pengguna dan peran

| Peran | Tanggung jawab | Boleh | Tidak boleh |
|---|---|---|---|
| Inventory | Terima barang, stok, transfer, waste, opname | Master item dan resep (ubah), penerimaan, stok, transfer, waste, opname | Melihat atau membuat jurnal |
| Purchasing | Supplier dan PO, memantau harga beli | PO dan supplier (buat, ubah), lihat stok dan penerimaan | Mengubah stok |
| Sales | Mencatat penjualan | Penjualan (buat, lihat) | Melihat data keuangan |
| Finance | Hutang, kas-bank, verifikasi jurnal | Kas-bank, pembayaran, jurnal (buat, ubah), lihat laporan | Menyetujui opname, menutup periode |
| Manajer Accounting (juga admin sistem, asumsi) | Approval, closing, laporan, pengguna | Semua laporan, approval opname, COA, periode, pengguna, audit log | - |

Supplier dan Head Chef bukan pengguna sistem. Head Chef meminta transfer dan memberi data resep lewat Inventory.

## 5. Ruang lingkup

**Termasuk:** master item, supplier, warehouse, resep; PO dan penerimaan; stok per warehouse dan batch; transfer, waste, opname; penjualan menu dan paket; COA, jurnal otomatis, HPP, kas-bank, hutang supplier; laba rugi, neraca, kartu stok; hak akses dan audit trail.

**Tidak termasuk:** reservasi dan CRM, payroll, integrasi EDC/POS, barcode dan printer label, e-Faktur dan pajak lanjutan, aplikasi mobile native, multi-cabang dan multi-mata uang, perangkat keras.

Lokasi simpan awal (asumsi): Gudang Kering, Chiller Seafood, Bar/Minuman, Kitchen Line.

## 6. Aturan bisnis

| ID | Aturan |
|---|---|
| BR-01 | Pengeluaran stok memakai FEFO (kedaluwarsa terdekat dulu). Batch melewati kedaluwarsa tidak boleh dialokasikan, harus dicatat sebagai waste |
| BR-02 | Biaya bahan per porsi = (qty bersih ÷ yield) × harga satuan. Susut trimming masuk biaya |
| BR-03 | HPP paket omakase = jumlah biaya bahan seluruh course dalam resep |
| BR-04 | Perpindahan stok ke Kitchen Line/Bar wajib lewat dokumen transfer |
| BR-05 | Selisih opname di atas 2% per item (asumsi) butuh persetujuan Manajer Accounting |
| BR-06 | Harga beli terakhir menjadi harga acuan PO berikutnya. HPP aktual di jurnal memakai biaya batch yang dialokasikan FEFO. Rata-rata tertimbang batch aktif dipakai sebagai biaya standar di layar resep |
| BR-07 | Transaksi di periode yang sudah ditutup tidak dapat diubah |
| BR-08 | Transaksi terposting tidak dihapus. Koreksi lewat dokumen atau jurnal balik |
| BR-09 | Setiap jurnal harus seimbang (total debit = total kredit) |

## 7. Kebutuhan fungsional

Prioritas MoSCoW: M = Must, S = Should. Modul mengacu ke bagian 9.

| ID | Kebutuhan | Pengguna | Prior. | Kriteria penerimaan | Modul |
|---|---|---|---|---|---|
| FR-01 | Kelola master item (satuan beli, satuan pakai, konversi, shelf life, stok minimum) | Inventory | M | Item hanya tersimpan bila satuan, konversi, shelf life terisi. Konversi > 0 | M2 |
| FR-02 | Buat PO ke supplier dan lacak status | Purchasing | M | PO memuat supplier, item, qty, harga acuan, status (DRAFT, DIKIRIM, SEBAGIAN, SELESAI, BATAL). PO DIKIRIM terkunci | M3 |
| FR-03 | Catat penerimaan terhadap PO | Inventory | M | Qty, batch, kedaluwarsa, suhu, no. faktur tercatat. Qty melebihi PO butuh persetujuan. Penerimaan sebagian mengubah status PO ke SEBAGIAN | M3 |
| FR-04 | Perbarui harga beli terakhir otomatis | Sistem | M | `items.harga_beli_terakhir` berubah setelah penerimaan disimpan | M3 |
| FR-05 | Stok real-time per warehouse dan batch, pengeluaran FEFO | Inventory | M | Pengeluaran mengambil kedaluwarsa terdekat lebih dulu | M4 |
| FR-06 | Stock opname dengan persetujuan selisih | Inventory, Mgr. Accounting | M | Selisih dihitung otomatis. Di atas toleransi status MENUNGGU_APPROVAL. Posting menghasilkan penyesuaian stok dan jurnal | M4 |
| FR-07 | Transfer stok antar-warehouse | Inventory | M | Dokumen memuat asal, tujuan, item, qty, status (DRAFT, DIKIRIM, SELESAI, BATAL). Stok tujuan bertambah setelah konfirmasi. Selisih qty terima dicatat dengan alasan | M4 |
| FR-08 | Catat waste dan trimming | Inventory | M | Waste punya jenis (TRIMMING, KEDALUWARSA, RUSAK, KESALAHAN) dan alasan, stok berkurang, jurnal terbentuk | M4 |
| FR-09 | Kelola resep dan yield per menu dan paket | Head Chef via Inventory | M | HPP per porsi terhitung dari resep dan yield | M5 |
| FR-10 | Catat penjualan, stok terpotong sesuai resep | Sales | M | Stok bahan berkurang per resep (FEFO), HPP tersimpan di item penjualan. Stok kurang butuh persetujuan Inventory | M5 |
| FR-11 | Peringatan stok minimum dan kedaluwarsa | Sistem | S | Tampil untuk stok < minimum dan kedaluwarsa ≤ 48 jam (asumsi): merah < 24 jam, kuning < 48 jam | M4, M7 |
| FR-12 | Kelola COA dan periode | Mgr. Accounting | M | Kode akun unik. Periode dapat dibuka dan ditutup | M2, M6 |
| FR-13 | Jurnal otomatis dari transaksi | Sistem | M | Tiap transaksi pada tabel bagian 8 menghasilkan jurnal seimbang | M6 |
| FR-14 | Hitung HPP per menu dan per periode | Sistem | M | HPP periode = jumlah `sale_items.hpp` = saldo akun HPP | M5, M6 |
| FR-15 | Kas-bank dan pembayaran hutang supplier | Finance | S | Pembayaran mengurangi hutang dan saldo kas-bank | M6 |
| FR-16 | Laporan laba rugi, neraca, kartu stok | Mgr. Accounting | M | Neraca seimbang (aset = kewajiban + ekuitas) | M7 |
| FR-17 | Closing periode | Mgr. Accounting | S | Transaksi bertanggal periode tertutup ditolak | M6 |
| FR-18 | Manajemen pengguna dan hak akses | Mgr. Accounting | M | Menu dan aksi sesuai peran. Akses di luar peran ditolak (403) | M1 |
| FR-19 | Audit trail | Sistem | S | Perubahan data penting mencatat pengguna, waktu, nilai lama dan baru | M1 |

## 8. Aturan jurnal otomatis

Disimpan sebagai data di `journal_mappings` (bukan hardcode). Akun mengacu COA di bagian 10.

| Peristiwa | Debit | Kredit |
|---|---|---|
| Penerimaan barang dari PO | Persediaan (sesuai kategori) | Hutang Usaha |
| Pembayaran supplier | Hutang Usaha | Kas/Bank |
| Penjualan | Kas/Bank | Pendapatan + Hutang PB1 |
| HPP penjualan | HPP | Persediaan |
| Waste dan trimming | Biaya Waste dan Susut | Persediaan |
| Opname selisih kurang | Selisih Persediaan | Persediaan |
| Opname selisih lebih | Persediaan | Selisih Persediaan |
| Transfer antar akun persediaan berbeda | Persediaan tujuan | Persediaan asal |
| Koreksi | Jurnal balik dari jurnal asal | |

Tarif PB1 10% (asumsi), dibuat parameter konfigurasi.

## 9. Modul dan urutan pengerjaan

Beban dalam hari-orang (HO). Kapasitas tim 2 orang (asumsi), total 71 HO, 9 minggu.

| Modul | Cakupan | FR | HO | Minggu |
|---|---|---|---|---|
| Analisis dan perancangan | UML, ERD, UI/UX, arsitektur | - | 8 | 1 |
| M1 + M2 Fondasi | Auth, RBAC, audit, master data | FR-01, 12, 18, 19 | 9 | 2-3 |
| M3 Pembelian dan penerimaan | PO, batch, harga terakhir | FR-02, 03, 04 | 8 | 2-3 |
| M4 Stok | FEFO, transfer, waste, opname, peringatan | FR-05, 06, 07, 08, 11 | 10 | 4-5 |
| M5 Resep dan penjualan | Resep, yield, penjualan, HPP | FR-09, 10, 14 | 7 | 4-5 |
| M6 Akuntansi | Jurnal otomatis, HPP, kas-bank, closing | FR-13, 15, 17 | 12 | 6-7 |
| M7 Laporan dan dashboard | Laba rugi, neraca, kartu stok, dashboard | FR-16, 11 | 6 | 6-7 |
| Pengujian dan perbaikan | Uji sistem, UAT | - | 7 | 8 |
| Deployment dan pelatihan | Pasang, migrasi data awal, training | - | 4 | 9 |

Urutan ini mengikuti ketergantungan data: master data → PO → stok → penjualan → jurnal → laporan.

## 10. COA awal (asumsi)

| Kode | Akun | Tipe |
|---|---|---|
| 1-1100 | Kas | Aset |
| 1-1200 | Bank | Aset |
| 1-1300 | Persediaan Seafood dan Bahan Segar | Aset |
| 1-1310 | Persediaan Bahan Kering | Aset |
| 1-1320 | Persediaan Minuman | Aset |
| 2-1100 | Hutang Usaha | Kewajiban |
| 2-1200 | Hutang PB1 | Kewajiban |
| 3-1000 | Modal | Ekuitas |
| 3-2000 | Laba Ditahan | Ekuitas |
| 4-1000 | Pendapatan Omakase | Pendapatan |
| 4-1100 | Pendapatan Minuman dan A la Carte | Pendapatan |
| 5-1000 | Harga Pokok Penjualan | Beban |
| 5-2000 | Biaya Waste dan Susut | Beban |
| 5-3000 | Selisih Persediaan | Beban |

## 11. Kebutuhan non-fungsional

| ID | Kategori | Kebutuhan (asumsi) |
|---|---|---|
| NFR-01 | Kinerja | Halaman dan simpan transaksi ≤ 3 detik pada 10 pengguna bersamaan |
| NFR-02 | Keamanan | Login per peran, kata sandi ter-hash, sesi berakhir otomatis, validasi input, CSRF dan XSS ditangani framework |
| NFR-03 | Integritas | Posting stok, jurnal, dan audit dalam satu transaksi DB. Transaksi terposting tidak dihapus |
| NFR-04 | Ketersediaan | Dapat diakses selama jam operasional |
| NFR-05 | Keandalan | Backup harian, binary log tiap jam, pemulihan ≤ 4 jam |
| NFR-06 | Kegunaan | Penerimaan dan transfer di tablet maksimal 5 langkah |
| NFR-07 | Auditabilitas | Perubahan mencatat pengguna, waktu, nilai lama dan baru |
| NFR-08 | Portabilitas | Ekspor laporan ke Excel dan PDF |

## 12. Contoh perhitungan acuan (untuk uji)

Nigiri salmon: neta 25 g, yield 70%, harga Rp400.000 per kg (Rp400 per gram). Bahan kotor = 25 ÷ 0,70 = 35,714 g. Biaya = 35,714 × Rp400 ≈ **Rp14.286 per potong**. Angka ilustrasi, dipakai sebagai test case HPP.

Jurnal penjualan Rp1.000.000 dengan PB1 10%: Dr Kas/Bank Rp1.100.000, Cr Pendapatan Rp1.000.000, Cr Hutang PB1 Rp100.000.

## 13. Skenario penerimaan (UAT, simulasi satu hari)

1. Purchasing membuat dan mengirim PO seafood dan bahan kering.
2. Inventory menerima barang dengan batch dan kedaluwarsa. Stok dan harga terakhir ter-update.
3. Inventory dan Head Chef transfer bahan ke Kitchen Line dan Bar.
4. Sales mencatat penjualan paket omakase dan minuman. Stok terpotong sesuai resep.
5. Inventory mencatat trimming dan waste, opname Chiller Seafood, Manajer Accounting menyetujui selisih.
6. Finance memverifikasi jurnal dan membayar satu faktur.
7. Manajer Accounting mencetak laba rugi dan neraca, menutup periode uji.

Lulus bila stok dan nilai sesuai hitungan manual, jurnal seimbang, dan akses sesuai peran.

## 14. Risiko

| Risiko | Mitigasi |
|---|---|
| Perubahan kebutuhan | Persetujuan desain, change request |
| Data master dan saldo awal terlambat | Template impor, validasi, opname awal |
| Staf mencatat di akhir shift | Tablet di area kerja, pelatihan |
| Aturan pajak atau akuntansi berubah | Aturan jurnal sebagai data (`journal_mappings`) |

## 15. Pertanyaan terbuka (perlu konfirmasi klien)

1. Daftar warehouse dan jam operasional yang sebenarnya.
2. Tarif PB1 dan struktur COA final.
3. Ambang toleransi opname dan batas suhu terima seafood.
4. Apakah server milik klien atau memakai VPS dari pengembang.
5. Daftar menu, paket omakase, resep, dan yield awal dari Head Chef.
