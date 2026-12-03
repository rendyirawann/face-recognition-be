# Backup database lama & database baru dari Excel sekolah

Panduan untuk operator server. Hasil akhirnya:

- database lama **utuh** (tidak dihapus) + satu berkas backup `pg_dump`;
- database **baru** berisi hanya sekolah dari Excel: sekolah, kelas, siswa,
  orang tua, wali kelas / guru BK, dan akun sekolah/admin/kios;
- kembali ke database lama cukup mengganti satu baris konfigurasi.

> **Berkas SQL hasil impor berisi data pribadi anak** (nama, NISN, nama dan
> nomor WA orang tua). Kirim lewat `scp`, jangan lewat chat, email, atau repo.
> Hapus dari server setelah impor selesai (langkah 8).

Sudah diuji dari awal sampai akhir pada PostgreSQL 17 + pgvector: database
kosong → API menjalankan migrasi 0001–0034 → bersihkan → impor (dua kali,
tanpa dobel) → login admin/wali kelas → pasang tablet → absen kartu.

---

## 0. Siapkan berkas impor (di komputer pengembang)

```bash
python face-recognition-be/tools/impor_sekolah/buat_sql.py database_sekolah/keluaran \
  "database_sekolah/<file SMPN 2>.xlsx=10257547:SMP" \
  "database_sekolah/<file SDN 104242>.xlsx=10200266:SD" \
  "database_sekolah/<file SMPN 6>.xlsx=70055264:SMP"
```

Format argumen: `<file.xlsx>=<NPSN>:<JENJANG>`. Keluarannya:

| Berkas | Isi |
|---|---|
| `00_bersihkan_bawaan.sql` | hapus 2.084 sekolah contoh (NPSN `SMT…`) + akunnya; nonaktifkan akun capdis/disdik bawaan |
| `01_impor_sekolah.sql` | sekolah, akun, kelas, guru, siswa, orang tua (satu transaksi, aman diulang) |
| `laporan_impor.md` | ringkasan + baris Excel yang perlu dibetulkan sekolah |

Kirim dua berkas SQL ke server:

```bash
scp database_sekolah/keluaran/0*.sql <user>@<server>:/root/impor-sekolah/
```

## 1. Perbarui kode & build API

```bash
cd <folder face-recognition-be>
git pull
cd api && cargo build --release      # wajib: berisi migrasi 0034 dan build.rs
```

Jangan lanjut kalau build gagal.

## 2. Backup database lama

```bash
STAMP=$(date +%Y%m%d-%H%M)
sudo mkdir -p /var/backups/absensi
sudo -u postgres pg_dump -Fc absensi > /var/backups/absensi/absensi-$STAMP.dump
sudo -u postgres pg_restore -l /var/backups/absensi/absensi-$STAMP.dump | head -5   # harus berisi daftar, bukan galat
sha256sum /var/backups/absensi/absensi-$STAMP.dump > /var/backups/absensi/absensi-$STAMP.dump.sha256
ls -lh /var/backups/absensi/
```

Foto wajah ada di folder storage API, bukan di database. Ikut dibackup:

```bash
sudo tar -czf /var/backups/absensi/storage-$STAMP.tar.gz -C <folder face-recognition-be>/api storage
```

Sesuaikan nama database (`absensi`) dan path storage bila di server berbeda
(lihat `DATABASE_URL` di `api/.env`).

## 3. Buat database baru

Ekstensi dipasang oleh `postgres` (superuser), karena pengguna aplikasi
biasanya tidak boleh `CREATE EXTENSION`:

```bash
sudo -u postgres createdb -O <pengguna-db-aplikasi> absensi_sekolah
sudo -u postgres psql -d absensi_sekolah -c "
  CREATE EXTENSION IF NOT EXISTS pgcrypto;
  CREATE EXTENSION IF NOT EXISTS vector;
  CREATE EXTENSION IF NOT EXISTS pg_trgm;
  CREATE EXTENSION IF NOT EXISTS btree_gin;
  CREATE EXTENSION IF NOT EXISTS unaccent;"
```

`<pengguna-db-aplikasi>` = nama pengguna di `DATABASE_URL`
(`postgres://<pengguna>:<sandi>@…/absensi`).

## 4. Arahkan aplikasi ke database baru

- `api/.env`: ganti nama database di ujung `DATABASE_URL`, `…/absensi` → `…/absensi_sekolah`
- `admin/.env`: `DB_DATABASE=absensi_sekolah`

Restart API. Saat start, API **membuat seluruh tabel sendiri** (migrasi
0001–0034). Pastikan lognya memuat `migrasi database mutakhir`. Lalu:

```bash
cd admin
php artisan optimize:clear
php artisan permission:cache-reset
# restart service admin (php-fpm / supervisor / docker, sesuai server)
```

## 5. Impor sekolah

```bash
sudo -u postgres psql -d absensi_sekolah -f /root/impor-sekolah/00_bersihkan_bawaan.sql
sudo -u postgres psql -d absensi_sekolah -f /root/impor-sekolah/01_impor_sekolah.sql
```

Kalau ada galat, seluruh impor dibatalkan (satu transaksi). Perbaiki
penyebabnya lalu jalankan lagi. Menjalankan ulang aman dan tidak menggandakan
data.

## 6. Periksa

```bash
sudo -u postgres psql -d absensi_sekolah -c "
SELECT s.npsn, s.name,
  (SELECT count(*) FROM classrooms c WHERE c.school_id=s.id) kelas,
  (SELECT count(*) FROM students st WHERE st.school_id=s.id) siswa,
  (SELECT count(*) FROM student_guardians g WHERE g.school_id=s.id) ortu
FROM schools s ORDER BY 1;"
```

Hasil yang diharapkan:

| NPSN | Sekolah | Kelas | Siswa | Orang tua |
|---|---|---|---|---|
| 10200266 | SDN 104242 LUBUK PAKAM | 12 | 348 | 348 |
| 10257547 | SMPN 2 SATU ATAP PATUMBAK | 13 | 401 | 401 |
| 70055264 | SMP NEGERI 6 TANJUNG MORAWA | 6 | 197 | 197 |

Lalu restart API sekali lagi (membuang cache), dan coba login dashboard
dengan `admin.10200266` / `Admin#2026`.

## 7. SEGERA: ganti sandi superadmin

Database baru dibuat dari migrasi, sehingga superadmin kembali ke sandi awal
`Superadmin#2026` yang tertulis di repo publik. Login lalu ganti sandinya
sebelum hal lain.

## 8. Hapus berkas data pribadi dari server

```bash
shred -u /root/impor-sekolah/*.sql && rmdir /root/impor-sekolah
```

## Yang berubah bagi pengguna

- **Akun per sekolah** (wajib ganti sandi saat login pertama):
  `<NPSN>` / `Sekolah#2026`, `admin.<NPSN>` / `Admin#2026`,
  `kios.<NPSN>` / `Kios#2026`.
- **Wali kelas SD**: `wali.10200266.<kelas>`, mis. `wali.10200266.1a`.
  **Guru BK SMP**: `bk.<NPSN>`, berperan admin sekolah. Sandi awal `Guru#2026`.
- **Tablet harus dipasangkan ulang.** Token tablet lama tersimpan di database
  lama. Buat perangkat lewat menu Perangkat Tablet (admin sekolah kini bisa,
  migrasi 0034), lalu masukkan kode pairing di tablet.
- **Akun aplikasi siswa/orang tua belum dibuat.** Buat per kelas lewat
  *Akun Siswa Massal*.
- **Notifikasi Telegram** baru jalan setelah setiap orang tua menautkan
  Telegram-nya (tombol di detail siswa).
- **Wajah siswa belum terdaftar.** Daftarkan lewat Pendaftaran Wajah, atau
  pakai kartu QR/barcode (menu Cetak Kartu Siswa).

## Kembali ke database lama

Kembalikan `DATABASE_URL` dan `DB_DATABASE` ke `absensi`, restart API dan
admin, lalu jalankan `php artisan optimize:clear`. Database baru tidak
mengganggu dan boleh dihapus kapan saja
(`sudo -u postgres dropdb absensi_sekolah`).
