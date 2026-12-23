# Backup dan Pemulihan Database

Panduan operasional untuk memenuhi NFR-05: backup harian, binary log tiap jam, dan pemulihan maksimal 4 jam.

## Persiapan

1. Pastikan `mysqldump` dan `gzip` tersedia di server.
2. Buat file `.env.backup` di root proyek (jangan di-commit) berisi:

   ```bash
   DB_HOST=127.0.0.1
   DB_PORT=3306
   DB_DATABASE=senju
   DB_USERNAME=backup_user
   DB_PASSWORD=rahasia
   BACKUP_DIR=/var/backups/senju
   RETENTION_DAYS=14
   ```

3. Beri izin eksekusi pada script:

   ```bash
   chmod +x scripts/backup-database.sh
   ```

4. Pastikan akun `backup_user` hanya punya izin baca yang dibutuhkan (`SELECT`, `LOCK TABLES`, `SHOW VIEW`, `TRIGGER`, `EVENT`, `RELOAD`, `REPLICATION CLIENT`).

## Jadwal backup harian

Tambahkan ke crontab pengguna aplikasi, misalnya setiap hari pukul 02.00:

```cron
0 2 * * * cd /var/www/senju && ./scripts/backup-database.sh >> /var/log/senju-backup.log 2>&1
```

Script menyimpan arsip `storage/backups/senju-YYYYMMDD-HHMMSS.sql.gz`, gagal bila arsip kosong, dan menghapus arsip lebih lama dari `RETENTION_DAYS`.

## Binary log tiap jam

Aktifkan binary log di `my.cnf` MySQL 8:

```ini
[mysqld]
log_bin = /var/log/mysql/mysql-bin
binlog_expire_logs_seconds = 259200
```

Salin binary log ke penyimpanan offsite tiap jam, misalnya lewat cron:

```cron
0 * * * * rsync -a --delete /var/log/mysql/mysql-bin.* backup@offsite:/backups/senju/binlog/
```

Contoh di atas memakai `rsync`; sesuaikan dengan penyimpanan offsite yang dipakai klien.

## Offsite dan enkripsi

- Salin arsip backup harian ke lokasi offsite (S3, object storage, atau server lain) setelah script selesai.
- Enkripsi arsip sebelum dikirim offsite, misalnya dengan `gpg --encrypt`, dan simpan kunci di tempat terpisah.
- Batasi akses direktori backup hanya untuk pengguna aplikasi dan operator backup.

## Prosedur pemulihan

Target: aplikasi dapat kembali melayani dalam 4 jam.

1. Hentikan aplikasi dan queue worker agar tidak ada penulisan baru:
   `php artisan down` lalu hentikan supervisor `queue:work`.
2. Siapkan database kosong baru dengan database dan pengguna yang sama.
3. Pulihkan backup harian terbaru:

   ```bash
   gunzip -c /var/backups/senju/senju-YYYYMMDD-HHMMSS.sql.gz | mysql -u root -p senju
   ```

4. Bila perlu, putar binary log sampai titik waktu sebelum insiden:

   ```bash
   mysqlbinlog /var/log/mysql/mysql-bin.000123 | mysql -u root -p senju
   ```

5. Bersihkan cache aplikasi dan jalankan pemeriksaan:

   ```bash
   php artisan optimize:clear
   php artisan migrate:status
   php artisan about
   ```

6. Verifikasi data:
   - jumlah baris `journals` dan `journal_lines` masuk akal;
   - total debit sama dengan total kredit;
   - saldo stok dan saldo akun persediaan dapat ditelusuri;
   - login dan halaman `/dashboard` dapat dibuka.
7. Jalankan kembali aplikasi dan queue worker (`php artisan up`).

## Uji restore berkala

- Lakukan uji restore ke database terpisah minimal sebulan sekali dan catat hasilnya.
- Ukur waktu restore untuk memastikan target 4 jam masih terpenuhi.
- Perbarui dokumen ini dan `STATUS.md` bila prosedur atau lokasi backup berubah.
