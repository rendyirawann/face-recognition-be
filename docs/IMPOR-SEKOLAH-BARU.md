# Server: backup database lama, database baru, impor CSV sekolah

Panduan untuk operator server. Cara impornya sama dengan di lokal
(`docs/DATABASE-LOKAL.md`): **migrasi API → `php artisan sekolah:impor`**.

Hasil akhirnya:

- database lama **utuh** (tidak dihapus) ditambah satu berkas backup `pg_dump`;
- database **baru** berisi hanya sekolah dari CSV;
- kembali ke database lama cukup mengganti satu baris konfigurasi.

> **CSV berisi data pribadi anak.** Kirim lewat `scp`, jangan lewat chat,
> email, atau repo. Hapus dari server setelah impor selesai (langkah 8).

## 0. Kirim CSV ke server

```bash
scp database_sekolah/csv/siswa-sekolah-baru.csv <user>@<server>:/root/impor-sekolah/
```

## 1. Perbarui kode & build API

```bash
cd <folder face-recognition-be>
git pull
cd api && cargo build --release      # berisi migrasi 0034–0036 dan build.rs
```

## 2. Backup database lama

```bash
STAMP=$(date +%Y%m%d-%H%M)
sudo mkdir -p /var/backups/absensi
sudo -u postgres pg_dump -Fc absensi > /var/backups/absensi/absensi-$STAMP.dump
sudo -u postgres pg_restore -l /var/backups/absensi/absensi-$STAMP.dump | head -5   # harus berisi daftar, bukan galat
sha256sum /var/backups/absensi/absensi-$STAMP.dump > /var/backups/absensi/absensi-$STAMP.dump.sha256
sudo tar -czf /var/backups/absensi/storage-$STAMP.tar.gz -C <folder face-recognition-be>/api storage   # foto wajah
```

Sesuaikan nama database (`absensi`) dengan `DATABASE_URL` di `api/.env`.

## 3. Buat database baru

```bash
sudo -u postgres createdb -O <pengguna-db-aplikasi> absensi_sekolah
sudo -u postgres psql -d absensi_sekolah -c "
  CREATE EXTENSION IF NOT EXISTS pgcrypto; CREATE EXTENSION IF NOT EXISTS vector;
  CREATE EXTENSION IF NOT EXISTS pg_trgm;  CREATE EXTENSION IF NOT EXISTS btree_gin;
  CREATE EXTENSION IF NOT EXISTS unaccent;"
```

Ekstensi dipasang oleh `postgres`, karena pengguna aplikasi biasanya tidak
boleh `CREATE EXTENSION`.

## 4. Arahkan aplikasi ke database baru & migrasi

- `api/.env`: ujung `DATABASE_URL` → `/absensi_sekolah`
- `admin/.env`: `DB_DATABASE=absensi_sekolah`

```bash
cd <folder face-recognition-be>/api && ./target/release/jargon-api migrate
```

Lalu restart service API.

## 5. Impor

```bash
cd <folder face-recognition-be>/admin
php artisan sekolah:impor /root/impor-sekolah/siswa-sekolah-baru.csv --bersihkan-contoh --coba
php artisan sekolah:impor /root/impor-sekolah/siswa-sekolah-baru.csv --bersihkan-contoh
php artisan permission:cache-reset
php artisan optimize:clear
# restart service admin
```

Laporan yang diharapkan: 3 sekolah dibuat, 31 kelas, 946 siswa, 946 orang
tua, 23 akun.

## 6. Periksa

Login dashboard sebagai `admin.10200266` / `Admin#2026`. Kelas 1A–6B harus
tampil lengkap dengan wali kelasnya.

## 7. SEGERA: ganti sandi superadmin

Database baru dibuat dari migrasi, sehingga superadmin kembali ke sandi awal
`Superadmin#2026` yang tertulis di repo publik.

## 8. Hapus CSV dari server

```bash
shred -u /root/impor-sekolah/siswa-sekolah-baru.csv && rmdir /root/impor-sekolah
```

## Setelah pindah

- **Tablet dipasangkan ulang.** Token lama ada di database lama. Admin
  sekolah kini bisa memasang tablet sendiri.
- **Akun aplikasi siswa/orang tua** dibuat lewat *Akun Siswa Massal*.
- **Wajah siswa** didaftarkan dari awal, atau siswa memakai kartu QR/barcode
  (*Cetak Kartu Siswa*).
- **Orang tua** menautkan Telegram dari detail siswa.
- **Nama aplikasi** "Absensi Sekolah" dapat diganti di menu Pengaturan.

## Kembali ke database lama

Kembalikan `DATABASE_URL` dan `DB_DATABASE` ke `absensi`, restart API dan
admin, lalu jalankan `php artisan optimize:clear`.
