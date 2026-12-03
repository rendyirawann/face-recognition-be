# Database lokal dengan data sekolah baru

Menjalankan seluruh sistem di komputer pengembang dengan database berisi
sekolah dari Excel: SDN 104242 Lubuk Pakam, SMPN 2 Satu Atap Patumbak, dan
SMP Negeri 6 Tanjung Morawa (946 siswa).

Urutannya: **database → migrasi API → impor CSV → jalankan aplikasi**.

> **Data siswa tidak pernah masuk repo.** Excel dan CSV-nya disimpan di
> folder `database_sekolah/`, di luar kedua repo. Repo ini publik, sedangkan
> file itu berisi nama anak, NISN, serta nama dan nomor WA orang tua.

---

## 1. PostgreSQL lokal

Memakai Podman (atau Docker, dengan perintah yang sama). Datanya disimpan di
volume `jargon-db-data`, jadi tetap ada setelah komputer dinyalakan ulang.

```bash
podman machine start                     # sekali, bila Podman belum menyala
podman run -d --name jargon-db-lokal \
  -e POSTGRES_USER=absensi -e POSTGRES_PASSWORD=absensi -e POSTGRES_DB=absensi \
  -v jargon-db-data:/var/lib/postgresql/data -p 5432:5432 \
  --restart unless-stopped docker.io/pgvector/pgvector:pg17
```

## 2. Migrasi API (membuat seluruh tabel)

`api/.env` (salin dari `api/.env.example`) minimal berisi:

```
DATABASE_URL=postgres://absensi:absensi@127.0.0.1:5432/absensi
JWT_SECRET=<string acak minimal 32 karakter>
REDIS_URL=
NOTIFY_ENABLED=false
```

```bash
cd face-recognition-be/api
cargo run -- migrate        # migrasi 0001–0036, lalu keluar
```

## 3. Buat CSV dari Excel

Excel sekolah diletakkan di `database_sekolah/`. Argumennya
`<file.xlsx>=<NPSN>:<JENJANG>`:

```bash
python face-recognition-be/tools/impor_sekolah/buat_csv.py database_sekolah/csv/siswa-sekolah-baru.csv \
  "database_sekolah/<file SMPN 2>.xlsx=10257547:SMP" \
  "database_sekolah/<file SDN 104242>.xlsx=10200266:SD" \
  "database_sekolah/<file SMPN 6>.xlsx=70055264:SMP"
```

Hasilnya satu CSV: **satu baris = satu siswa**, pemisah `;`, dan bisa dibuka
di Excel. Kolom `catatan` menandai baris yang perlu dibetulkan sekolah (NISN
dobel, nomor WA tidak valid, dan sebagainya). Setelah dibetulkan di Excel,
simpan lagi sebagai CSV lalu impor ulang.

Kolom CSV:

| Kolom | Isi |
|---|---|
| `npsn`, `nama_sekolah`, `jenjang` | sekolah (jenjang: SD/SMP/SMA/SMK/SLB/TK/PAUD) |
| `kelas`, `tingkat` | nama kelas (mis. `1A`, `VII A`, `VII-1`) dan tingkat 1–12 |
| `nama_siswa`, `nisn`, `jenis_kelamin` | NISN 10 digit atau kosong; L/P |
| `nama_orang_tua`, `wa_orang_tua` | orang tua utama |
| `nama_guru`, `wa_guru`, `peran_guru` | `wali_kelas` (SD) atau `guru_bk` (SMP) |
| `catatan` | diabaikan saat impor |

## 4. Impor

```bash
cd face-recognition-be/admin
php artisan sekolah:impor ../../database_sekolah/csv/siswa-sekolah-baru.csv --bersihkan-contoh --coba   # periksa dulu
php artisan sekolah:impor ../../database_sekolah/csv/siswa-sekolah-baru.csv --bersihkan-contoh         # simpan
php artisan permission:cache-reset
```

- `--coba` menjalankan seluruh impor lalu membatalkannya, jadi hanya
  menampilkan laporan.
- `--bersihkan-contoh` (khusus database baru) menghapus 2.084 sekolah contoh
  SUMUT dari migrasi 0020 beserta akun otomatisnya, dan menonaktifkan akun
  capdis/disdik bawaan. Sekolah yang sudah punya siswa tidak pernah dihapus.
- **Aman diulang.** Siswa dicocokkan lewat NISN, atau lewat nama + kelas bila
  NISN kosong. Akun dicocokkan lewat username. Impor kedua hanya memperbarui
  data.
- **Satu transaksi.** Kalau satu baris gagal, seluruh impor batal, dan
  pesannya menyebut nomor baris CSV-nya.

## 5. Jalankan aplikasi

`admin/.env` untuk lokal (tanpa Redis):

```
DB_HOST=127.0.0.1
DB_DATABASE=absensi
DB_USERNAME=absensi
DB_PASSWORD=absensi
SESSION_DRIVER=file
CACHE_STORE=file
QUEUE_CONNECTION=sync
APP_URL=http://127.0.0.1:8000
ABSENSI_API_URL=http://127.0.0.1:8080
ABSENSI_API_PUBLIC_URL=http://localhost:8080
```

```bash
cd face-recognition-be/api   && cargo run -- serve                                 # API   :8080
cd face-recognition-be/admin && php artisan serve --host=127.0.0.1 --port=8000     # dashboard :8000
```

Buka `http://127.0.0.1:8000/admin`.

## Akun

Semua akun wajib ganti sandi saat login pertama.

| Akun | Username | Sandi awal | Peran |
|---|---|---|---|
| Superadmin | `superadmin` | `Superadmin#2026` | semua sekolah |
| Sekolah | `10200266`, `10257547`, `70055264` | `Sekolah#2026` | pantau sekolahnya |
| Admin sekolah | `admin.<NPSN>` | `Admin#2026` | kelola sekolahnya |
| Tablet kios | `kios.<NPSN>` | `Kios#2026` | absensi wajah/kartu & pendaftaran wajah |
| Wali kelas SD | `wali.10200266.<kelas>`, mis. `wali.10200266.1a` | `Guru#2026` | guru |
| Guru BK SMP | `bk.10257547`, `bk.70055264` | `Guru#2026` | admin sekolah |

Admin sekolah dan guru BK kini bisa (migrasi 0034 & 0036): memasang tablet,
membuat akun aplikasi siswa/orang tua (*Akun Siswa Massal*), menambah orang
tua, membuat tautan Telegram, dan mengimpor siswa.

## Yang disesuaikan untuk database ini

- **Nama aplikasi** diambil dari *Pengaturan* (`site_name`), tidak lagi
  ditulis mati "SMKS Sinar Husni". Database baru memakai "Absensi Sekolah"
  (migrasi 0035); ganti di menu Pengaturan.
- **Pemilih Cabang Dinas** hanya muncul bila ada lebih dari satu wilayah yang
  membawahi sekolah. Begitu juga tabel "Kehadiran per Cabang Dinas" di
  dashboard.
- **Menu PKL** hanya muncul bila ada SMK dalam cakupan akun.
- **Rekap per Kelas** tanpa sekolah terpilih menampilkan ajakan memilih
  sekolah, bukan galat 400.
- **Pilihan Kabupaten/Kota** di halaman Sekolah hanya berisi kabupaten/kota.

## Mulai ulang dari nol

```bash
podman exec jargon-db-lokal psql -U absensi -d postgres -c "DROP DATABASE absensi WITH (FORCE)" -c "CREATE DATABASE absensi"
# lalu ulangi langkah 2 dan 4
```
