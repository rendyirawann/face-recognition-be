# Deploy ke server dev DSS (Docker + Nginx Proxy Manager)

Target:

```
https://development-dss.deliserdangkab.go.id/absensi/admin/   dashboard
https://development-dss.deliserdangkab.go.id/absensi/v1/...   API (aplikasi siswa & tablet kios)
https://development-dss.deliserdangkab.go.id/absensi/         aplikasi web siswa (opsional, lihat §9)
```

Isi database: tiga sekolah dari `database_sekolah/` (SDN 104242 Lubuk Pakam,
SMPN 2 Satu Atap Patumbak, SMP Negeri 6 Tanjung Morawa), yaitu 946 siswa,
31 kelas, dan wali kelas / guru BK.

## Gambaran

Server dev memakai **Nginx Proxy Manager (NPM)**: satu domain, dan setiap
aplikasi dipasang di sub-path yang diteruskan ke container lewat namanya
(seperti `/website-kb/` → `website-kb:8080`).

Sistem ini sudah membawa nginx sendiri (`jargon-nginx`) yang menjadi satu
pintu masuk untuk dashboard, API, dan aplikasi web. Jadi NPM cukup meneruskan
**satu** lokasi:

```
browser ──▶ NPM ──/absensi/…──▶ jargon-nginx:80 ──┬─ /admin/* ──▶ jargon-admin:8000 (Laravel)
                (buang /absensi)                    ├─ /v1/*    ──▶ jargon-api:8080   (Rust)
                                                    └─ /*       ──▶ jargon-web:80     (Flutter web)
                                     jargon-postgres (pgvector) · jargon-redis
```

Tidak ada port yang dibuka ke publik selain milik NPM.

---

## 1. Prasyarat di server

- Docker Engine + Docker Compose v2 (`docker compose version`).
- NPM sudah berjalan dan memegang domain `development-dss.deliserdangkab.go.id`.
- **HTTPS untuk domain itu** (tab *SSL* di NPM, Let's Encrypt). Ini wajib:
  - kamera (absen wajah & scan QR) hanya diizinkan browser di HTTPS;
  - dashboard memaksa URL `https://` saat `APP_ENV=production`, yang
    dibutuhkan agar awalan `/absensi` ikut di setiap tautan.
- RAM minimal 4 GB untuk build (image API Rust dan Flutter web cukup berat),
  sekitar 1,5 GB saat berjalan.

## 2. Ambil kode

Kedua repo harus **bersebelahan**, karena compose membangun aplikasi web dari
`../face-recognition-fe`:

```bash
mkdir -p /opt/absensi && cd /opt/absensi
git clone https://github.com/rendyirawann/face-recognition-be.git
git clone https://github.com/rendyirawann/face-recognition-fe.git
cd face-recognition-be
```

## 3. Cari nama jaringan Docker milik NPM

`jargon-nginx` harus berada di jaringan yang sama dengan NPM, supaya NPM bisa
memanggilnya dengan nama:

```bash
docker ps --format '{{.Names}}' | grep -i -E 'npm|proxy'          # nama container NPM
docker inspect <container-npm> --format '{{range $k, $v := .NetworkSettings.Networks}}{{$k}} {{end}}'
```

Catat nama jaringannya (contoh: `npm_default`). Pakai di §5 sebagai
`<JARINGAN_NPM>`.

## 4. `.env`

```bash
./setup.sh            # membuat .env berisi JWT_SECRET, SECRETS_KEY_HEX, APP_KEY acak
```

Lalu sunting `.env`. Baris-baris ini wajib ada / diganti:

```ini
APP_ENV=production
APP_DEBUG=false
PUBLIC_URL=https://development-dss.deliserdangkab.go.id/absensi

# Password database: ganti, jangan pakai 'absensi'.
POSTGRES_PASSWORD=<acak, mis. hasil: openssl rand -hex 16>

# Port hanya di localhost server, BUKAN publik. Port 80/443 milik NPM.
HTTP_PORT=127.0.0.1:18080
POSTGRES_PORT=127.0.0.1:55432

# Notifikasi Telegram (boleh diisi belakangan).
NOTIFY_ENABLED=false
TELEGRAM_BOT_TOKEN=
TELEGRAM_BOT_USERNAME=
TELEGRAM_WEBHOOK_SECRET=
```

`PUBLIC_URL` dipakai bersama oleh dashboard (`APP_URL`, alamat API yang dipanggil
browser) dan API (tautan berkas). Tanpa garis miring di ujung.

## 5. Penyesuaian compose untuk server ini

Buat berkas `docker-compose.dss.yml` di samping `docker-compose.yml`. Berkas
ini milik server, tidak perlu di-commit:

```yaml
# Penyesuaian khusus server dev DSS: sub-path /absensi di balik NPM.
services:
  admin:
    environment:
      # Aset Metronic: /absensi/admin/assets/... (awalan sub-path + /admin).
      ASSET_URL: /absensi/admin

  web:
    build:
      args:
        BASE_HREF: /absensi/
        API_BASE_URL: https://development-dss.deliserdangkab.go.id/absensi

  nginx:
    networks:
      - default
      - npm

networks:
  npm:
    external: true
    name: <JARINGAN_NPM>        # dari §3
```

Semua perintah compose selanjutnya memakai **kedua** berkas:

```bash
alias dc='docker compose -f docker-compose.yml -f docker-compose.dss.yml'
```

## 6. Build & jalankan

```bash
dc build            # pertama kali 10–25 menit (Rust + Flutter)
dc up -d
dc ps               # semua "running"; postgres & redis "healthy"
dc logs api | grep -i migrasi      # harus ada: "migrasi database mutakhir"
```

Saat start, API membuat seluruh tabel sendiri (migrasi `0001`–`0036`). Tidak
ada langkah migrasi manual.

Periksa dari server sendiri, sebelum NPM disentuh:

```bash
curl -s http://127.0.0.1:18080/health | head -c 200            # {"success":true,...}
curl -s -o /dev/null -w '%{http_code}\n' http://127.0.0.1:18080/admin/login   # 200
```

## 7. Nginx Proxy Manager

Buka proxy host `development-dss.deliserdangkab.go.id` → tab **Advanced**
(ikon gerigi). Tambahkan blok ini, dengan pola yang sama seperti blok
`/perizinan-ds-ws/` dan `/website-wbs-ws/` yang sudah ada di sana:

```nginx
location = /absensi { return 301 /absensi/; }

location ^~ /absensi/ {
    # Resolver Docker + variabel: NPM tetap bisa start walau container
    # absensi sedang mati (proxy_pass ke nama tetap akan membuat NPM gagal
    # memuat konfigurasi).
    resolver 127.0.0.11 valid=30s;
    set $absensi_upstream http://jargon-nginx:80;
    rewrite ^/absensi/(.*)$ /$1 break;
    proxy_pass $absensi_upstream;

    proxy_http_version 1.1;
    proxy_set_header Host               $host;
    proxy_set_header X-Real-IP          $remote_addr;
    proxy_set_header X-Forwarded-For    $proxy_add_x_forwarded_for;
    proxy_set_header X-Forwarded-Proto  $scheme;
    proxy_set_header X-Forwarded-Prefix /absensi;

    client_max_body_size 16m;    # foto pendaftaran wajah
    proxy_read_timeout   120s;   # ekspor/rekap besar
}
```

Simpan. Status proxy host harus tetap **Online**. Kalau menjadi *Offline*,
lihat log NPM; biasanya karena salah ketik di blok di atas.

Cara lain, lewat **Custom Locations** (seperti `/website-kb/`): Location
`/absensi/`, Scheme `http`, Forward Hostname `jargon-nginx`, Port `80`, dan di
kotak gerigi isi baris `rewrite ^/absensi/(.*)$ /$1 break;` ditambah
`proxy_set_header X-Forwarded-Prefix /absensi;` dan
`client_max_body_size 16m;`. Pilih salah satu cara saja, jangan keduanya.

## 8. Impor data sekolah terbaru

CSV dibuat dari Excel di `database_sekolah/` (di komputer pengembang; lihat
`docs/DATABASE-LOKAL.md` §3). Versi yang dipakai: `siswa-sekolah-baru.csv`
(946 siswa).

> **CSV berisi data pribadi anak.** Kirim lewat `scp`, jangan lewat chat,
> email, atau repo, dan hapus setelah impor.

```bash
# dari komputer pengembang
scp database_sekolah/csv/siswa-sekolah-baru.csv <user>@<server>:/tmp/

# di server
docker cp /tmp/siswa-sekolah-baru.csv jargon-admin:/tmp/siswa.csv
dc exec admin php artisan sekolah:impor /tmp/siswa.csv --bersihkan-contoh --coba    # laporan saja
dc exec admin php artisan sekolah:impor /tmp/siswa.csv --bersihkan-contoh           # simpan
dc exec admin php artisan permission:cache-reset
dc exec admin rm /tmp/siswa.csv && shred -u /tmp/siswa-sekolah-baru.csv
```

Laporan yang diharapkan:

| Hal | Jumlah |
|---|---|
| sekolah contoh dihapus | 2084 |
| akun capdis/disdik dinonaktifkan | 15 |
| sekolah dibuat | 3 |
| akun dibuat | 23 |
| kelas dibuat | 31 |
| siswa dibuat | 946 |
| orang tua dibuat | 946 |

Impor aman diulang: setelah sekolah membetulkan CSV (kolom `catatan` menandai
43 baris), jalankan ulang perintah yang sama **tanpa** `--bersihkan-contoh`.

## 9. Periksa

1. `https://development-dss.deliserdangkab.go.id/absensi/admin`: halaman
   login dengan nama "Absensi Sekolah", tampil rapi (bukan HTML polos tanpa
   gaya).
2. Login `superadmin` / `Superadmin#2026`, lalu **segera ganti sandinya**:
   sandi itu tertulis di repo publik.
3. Login `admin.10200266` / `Admin#2026`. Kelas 1A–6B tampil dengan wali
   kelasnya.
4. Menu **Absensi Wajah**: kamera menyala. Kalau ditolak, berarti halaman
   tidak dibuka lewat HTTPS.
5. `https://…/absensi/v1/health` menjawab `{"success":true,...}`.

**Aplikasi web siswa (`/absensi/`) — keterbatasan yang diketahui.** Build
Docker menyalakan `API_SAME_ORIGIN`, dan di kode aplikasi pengaturan itu
**mengalahkan** `API_BASE_URL`. Akibatnya aplikasi web mengira API ada di
`https://development-dss.deliserdangkab.go.id/v1` (tanpa `/absensi`) dan
gagal login. Dashboard, tablet kios, dan APK siswa **tidak** terpengaruh.

Pilihan:

- abaikan aplikasi web; siswa memakai APK (§10). Ini yang disarankan untuk
  server dev;
- atau di layar login aplikasi web, isi alamat server manual:
  `https://development-dss.deliserdangkab.go.id/absensi` (tersimpan di
  browser);
- perbaikan permanen di kode: `API_BASE_URL` harus menang atas
  `API_SAME_ORIGIN` (`face-recognition-fe/lib/core/api_config.dart`,
  `defaultBaseUrl`).

## 10. Tablet kios & APK siswa

**APK Kios** menyimpan alamat dashboard saat build, jadi perlu build khusus
untuk server ini:

```bash
cd face-recognition-fe/kiosk
flutter build apk --release --dart-define=BASE_URL=https://development-dss.deliserdangkab.go.id/absensi
```

Di tablet: login `kios.<NPSN>` / `Kios#2026`, lalu masukkan kode pairing dari
menu *Perangkat Tablet* (admin sekolah bisa membuatnya).

**APK Siswa** tidak perlu build ulang. Di layar login → *Alamat Server*, isi
`https://development-dss.deliserdangkab.go.id/absensi`. Akun siswa dibuat
dulu per kelas lewat dashboard → *Akun Siswa Massal*.

## 11. Akun

Semua wajib ganti sandi saat login pertama.

| Username | Sandi awal | Untuk |
|---|---|---|
| `superadmin` | `Superadmin#2026` | semua sekolah |
| `10200266`, `10257547`, `70055264` | `Sekolah#2026` | pantau sekolahnya |
| `admin.<NPSN>` | `Admin#2026` | kelola sekolahnya |
| `kios.<NPSN>` | `Kios#2026` | tablet absensi |
| `wali.10200266.<kelas>` (mis. `.1a`) | `Guru#2026` | wali kelas SD |
| `bk.10257547`, `bk.70055264` | `Guru#2026` | guru BK SMP (admin sekolah) |

## 12. Pembaruan berikutnya

```bash
cd /opt/absensi/face-recognition-be && git pull
cd ../face-recognition-fe && git pull
cd ../face-recognition-be
dc build && dc up -d                 # migrasi baru berjalan sendiri saat API start
dc exec admin php artisan permission:cache-reset
```

## 13. Backup

```bash
STAMP=$(date +%Y%m%d-%H%M)
docker exec jargon-postgres pg_dump -U absensi -Fc absensi > /var/backups/absensi-$STAMP.dump
docker run --rm -v jargon-go_api-storage:/data -v /var/backups:/out alpine \
    tar -czf /out/absensi-storage-$STAMP.tar.gz -C /data .        # foto pendaftaran wajah
```

Pulihkan database:
`docker exec -i jargon-postgres pg_restore -U absensi -d absensi --clean < berkas.dump`.

## Masalah umum

| Gejala | Penyebab | Perbaikan |
|---|---|---|
| NPM: proxy host *Offline* setelah simpan | salah ketik di blok Advanced | cek log NPM; bandingkan dengan §7 |
| 502 Bad Gateway di `/absensi/` | `jargon-nginx` tidak satu jaringan dengan NPM | §3 & §5; `docker network inspect <JARINGAN_NPM>` harus memuat `jargon-nginx` |
| Dashboard tampil tanpa gaya (HTML polos) | `ASSET_URL` bukan `/absensi/admin` | §5, lalu `dc up -d admin` |
| Login berhasil tapi dialihkan ke `/admin/...` tanpa `/absensi` | `APP_ENV` bukan `production` atau `PUBLIC_URL` salah | §4, lalu `dc up -d admin` |
| Kamera tidak menyala | halaman dibuka lewat `http://` | aktifkan SSL di NPM |
| `dc up` gagal: port 80 sudah dipakai | `HTTP_PORT` belum diubah | §4: `HTTP_PORT=127.0.0.1:18080` |
| Aplikasi web siswa gagal login | keterbatasan `API_SAME_ORIGIN` | §9 |
| Menu baru tidak muncul setelah update | cache izin | `dc exec admin php artisan permission:cache-reset` |
