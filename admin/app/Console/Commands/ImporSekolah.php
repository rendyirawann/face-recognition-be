<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Impor sekolah, kelas, wali kelas / guru BK, siswa, dan orang tua dari CSV.
 *
 *   php artisan sekolah:impor database_sekolah/csv/siswa-sekolah-baru.csv
 *   php artisan sekolah:impor file.csv --coba                  (tanpa menyimpan)
 *   php artisan sekolah:impor file.csv --bersihkan-contoh      (database BARU)
 *
 * CSV dibuat oleh tools/impor_sekolah/buat_csv.py dari Excel sekolah. Satu
 * baris = satu siswa; kolom: npsn;nama_sekolah;jenjang;kelas;tingkat;
 * nama_siswa;nisn;jenis_kelamin;nama_orang_tua;wa_orang_tua;nama_guru;
 * wa_guru;peran_guru;catatan. Pemisah ';' atau ',' dikenali sendiri.
 *
 * AMAN DIULANG: sekolah dicocokkan lewat NPSN, kelas lewat nama + tahun ajaran
 * aktif, siswa lewat NISN (atau nama + kelas bila NISN kosong), akun lewat
 * username. Menjalankan dua kali tidak menggandakan apa pun; menjalankan
 * setelah CSV dibetulkan memperbarui datanya.
 *
 * SATU TRANSAKSI: satu baris gagal, seluruh impor batal.
 *
 * Akun yang dibuat (sandi awal, wajib diganti saat login pertama):
 *   <NPSN> (sekolah), admin.<NPSN> (admin), kios.<NPSN> (kios)
 *   wali.<NPSN>.<kelas> (guru, wali kelas)  — dari peran_guru = wali_kelas
 *   bk.<NPSN> (admin, guru BK)              — dari peran_guru = guru_bk
 */
class ImporSekolah extends Command
{
    protected $signature = 'sekolah:impor
        {csv : Path file CSV}
        {--wilayah=1207 : Kode wilayah (tabel regions) untuk sekolah baru; 1207 = Kab. Deli Serdang}
        {--bersihkan-contoh : Hapus sekolah contoh migrasi 0020 (NPSN SMT…) yang belum punya siswa, dan nonaktifkan akun capdis/disdik bawaan}
        {--coba : Jalankan tanpa menyimpan apa pun (laporan saja)}';

    protected $description = 'Impor sekolah, kelas, guru, siswa, dan orang tua dari CSV (aman diulang)';

    private const KOLOM_WAJIB = ['npsn', 'nama_sekolah', 'jenjang', 'kelas', 'tingkat', 'nama_siswa', 'nisn',
        'jenis_kelamin', 'nama_orang_tua', 'wa_orang_tua', 'nama_guru', 'wa_guru', 'peran_guru'];

    private const SANDI = [
        'sekolah' => 'Sekolah#2026',
        'admin' => 'Admin#2026',
        'kios' => 'Kios#2026',
        'guru' => 'Guru#2026',
    ];

    /** @var array<string, string> cache hash per sandi */
    private array $hash = [];

    /** @var array<string, int> */
    private array $hitung = [];

    public function handle(): int
    {
        $baris = $this->bacaCsv($this->argument('csv'));
        $this->info(count($baris).' baris siswa dibaca.');

        $tahun = DB::table('academic_years')->where('is_active', true)->value('id');
        if (! $tahun) {
            $this->error('Tidak ada tahun ajaran aktif (tabel academic_years). Jalankan migrasi API lebih dulu.');

            return self::FAILURE;
        }
        $wilayah = DB::table('regions')->where('code', $this->option('wilayah'))->value('id');
        if (! $wilayah) {
            $this->warn("Kode wilayah {$this->option('wilayah')} tidak ada; sekolah dibuat tanpa wilayah.");
        }

        DB::beginTransaction();
        try {
            if ($this->option('bersihkan-contoh')) {
                $this->bersihkanContoh();
            }
            foreach (collect($baris)->groupBy('npsn') as $npsn => $siswaSekolah) {
                $this->imporSekolah((string) $npsn, $siswaSekolah->all(), $tahun, $wilayah);
            }

            if ($this->option('coba')) {
                DB::rollBack();
                $this->warn('Mode --coba: tidak ada yang disimpan.');
            } else {
                DB::commit();
            }
        } catch (\Throwable $e) {
            DB::rollBack();
            $this->error('Impor dibatalkan, tidak ada yang tersimpan: '.$e->getMessage());

            return self::FAILURE;
        }

        $this->table(['Hal', 'Jumlah'], collect($this->hitung)->map(fn ($n, $k) => [$k, $n])->values()->all());
        $this->line('Sesudahnya: php artisan permission:cache-reset');

        return self::SUCCESS;
    }

    // =================================================================

    /** @return list<array<string, string>> */
    private function bacaCsv(string $path): array
    {
        if (! is_file($path)) {
            throw new RuntimeException("File tidak ditemukan: {$path}");
        }
        $isi = file_get_contents($path);
        $isi = preg_replace('/^\xEF\xBB\xBF/', '', $isi);               // BOM UTF-8
        $baris = preg_split('/\r\n|\n|\r/', trim($isi));
        $pemisah = substr_count($baris[0], ';') >= substr_count($baris[0], ',') ? ';' : ',';
        $kepala = array_map(fn ($k) => strtolower(trim($k)), str_getcsv($baris[0], $pemisah));
        $kurang = array_diff(self::KOLOM_WAJIB, $kepala);
        if ($kurang) {
            throw new RuntimeException('Kolom CSV kurang: '.implode(', ', $kurang));
        }

        $hasil = [];
        foreach (array_slice($baris, 1) as $i => $b) {
            if (trim($b) === '') {
                continue;
            }
            $nilai = str_getcsv($b, $pemisah);
            $r = [];
            foreach ($kepala as $j => $k) {
                $r[$k] = trim($nilai[$j] ?? '');
            }
            $r['_baris'] = $i + 2;
            if ($r['npsn'] === '' || $r['nama_siswa'] === '' || $r['kelas'] === '') {
                throw new RuntimeException("Baris {$r['_baris']}: npsn, kelas, dan nama_siswa wajib diisi.");
            }
            if (! in_array(strtoupper($r['jenjang']), ['PAUD', 'TK', 'SD', 'SMP', 'SMA', 'SMK', 'SLB'], true)) {
                throw new RuntimeException("Baris {$r['_baris']}: jenjang '{$r['jenjang']}' tidak dikenal.");
            }
            if ($r['nisn'] !== '' && ! preg_match('/^\d{10}$/', $r['nisn'])) {
                throw new RuntimeException("Baris {$r['_baris']}: NISN '{$r['nisn']}' harus 10 digit atau dikosongkan.");
            }
            $hasil[] = $r;
        }

        // NISN harus unik: dua siswa dengan NISN sama di CSV -> tolak, sebelum
        // basis data menolaknya di tengah jalan dengan pesan yang lebih kabur.
        $dobel = collect($hasil)->where('nisn', '!=', '')->groupBy('nisn')->filter(fn ($g) => $g->count() > 1);
        if ($dobel->isNotEmpty()) {
            $contoh = $dobel->map(fn ($g, $n) => $n.' (baris '.$g->pluck('_baris')->implode(', ').')')->take(5)->implode('; ');
            throw new RuntimeException("NISN dipakai lebih dari satu siswa: {$contoh}. Betulkan atau kosongkan.");
        }

        return $hasil;
    }

    private function sandi(string $peran): string
    {
        return $this->hash[$peran] ??= Hash::make(self::SANDI[$peran]);
    }

    private function tambah(string $hal, int $n = 1): void
    {
        $this->hitung[$hal] = ($this->hitung[$hal] ?? 0) + $n;
    }

    /** Buat akun bila belum ada (username), pasang perannya. Akun yang ada tidak ditimpa sandinya. */
    private function akun(string $username, string $nama, string $peran, string $jenisSandi, string $schoolId, array $lain = []): string
    {
        $ada = DB::table('users')->where('username', $username)->first();
        if ($ada) {
            DB::table('users')->where('id', $ada->id)->update(array_merge([
                'name' => $nama, 'school_id' => $schoolId, 'deleted_at' => null, 'updated_at' => now(),
            ], $lain));
            $id = $ada->id;
        } else {
            $id = (string) Str::uuid();
            DB::table('users')->insert(array_merge([
                'id' => $id, 'name' => $nama, 'username' => $username,
                'email' => strtolower($username).'@sekolah.local',
                'password' => $this->sandi($jenisSandi), 'school_id' => $schoolId,
                'is_active' => true, 'must_change_password' => true,
                'created_at' => now(), 'updated_at' => now(),
            ], $lain));
            $this->tambah('akun dibuat');
        }
        $roleId = DB::table('roles')->where('name', $peran)->where('guard_name', 'web')->value('id');
        if (! $roleId) {
            throw new RuntimeException("Peran '{$peran}' tidak ada. Jalankan migrasi API lebih dulu.");
        }
        DB::table('model_has_roles')->insertOrIgnore([
            'role_id' => $roleId, 'model_type' => 'App\\Models\\User', 'model_id' => $id,
        ]);

        return $id;
    }

    private function imporSekolah(string $npsn, array $siswa, string $tahun, ?string $wilayah): void
    {
        $pertama = $siswa[0];
        $nama = $pertama['nama_sekolah'];
        $jenjang = strtoupper($pertama['jenjang']);

        $schoolId = DB::table('schools')->where('npsn', $npsn)->value('id');
        if ($schoolId) {
            DB::table('schools')->where('id', $schoolId)->update([
                'name' => $nama, 'jenjang' => $jenjang, 'deleted_at' => null, 'is_active' => true, 'updated_at' => now(),
            ]);
        } else {
            $schoolId = (string) Str::uuid();
            DB::table('schools')->insert([
                'id' => $schoolId, 'npsn' => $npsn, 'name' => $nama,
                'slug' => Str::slug($nama).'-'.$npsn, 'jenjang' => $jenjang, 'status' => 'negeri',
                'region_id' => $wilayah, 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->tambah('sekolah dibuat');
        }
        $this->info("• {$nama} ({$npsn}, {$jenjang}): ".count($siswa).' siswa');

        $this->akun($npsn, $nama, 'sekolah', 'sekolah', $schoolId);
        $this->akun("admin.{$npsn}", "Admin {$nama}", 'admin', 'admin', $schoolId);
        $this->akun("kios.{$npsn}", "Kios {$nama}", 'kios', 'kios', $schoolId);

        foreach (collect($siswa)->groupBy('kelas') as $namaKelas => $isiKelas) {
            $k = $isiKelas->first();
            $waliId = null;
            if ($k['nama_guru'] !== '') {
                $guruLain = ['no_wa' => $k['wa_guru'] ?: null, 'phone' => $k['wa_guru'] ? substr($k['wa_guru'], 0, 15) : null];
                if ($k['peran_guru'] === 'guru_bk') {
                    // Satu guru BK per sekolah, berperan admin (lihat docs/AKUN.md).
                    $this->akun("bk.{$npsn}", $k['nama_guru'], 'admin', 'guru', $schoolId, $guruLain + ['position' => 'Guru BK']);
                } else {
                    $slugKelas = Str::lower(preg_replace('/[^A-Za-z0-9]/', '', $namaKelas));
                    $waliId = $this->akun("wali.{$npsn}.{$slugKelas}", $k['nama_guru'], 'guru', 'guru', $schoolId, $guruLain + ['position' => 'Wali Kelas']);
                }
            }

            $kelasId = DB::table('classrooms')->where('school_id', $schoolId)
                ->where('academic_year_id', $tahun)->where('name', $namaKelas)->value('id');
            $dataKelas = [
                'grade_level' => (int) $k['tingkat'] ?: 1,
                'homeroom_teacher_id' => $waliId,
                'capacity' => max(40, $isiKelas->count()),
                'is_active' => true, 'deleted_at' => null, 'updated_at' => now(),
            ];
            if ($kelasId) {
                DB::table('classrooms')->where('id', $kelasId)->update($dataKelas);
            } else {
                $kelasId = (string) Str::uuid();
                DB::table('classrooms')->insert($dataKelas + [
                    'id' => $kelasId, 'school_id' => $schoolId, 'academic_year_id' => $tahun,
                    'name' => $namaKelas, 'created_at' => now(),
                ]);
                $this->tambah('kelas dibuat');
            }

            foreach ($isiKelas as $s) {
                $this->imporSiswa($s, $schoolId, $kelasId);
            }
        }
    }

    private function imporSiswa(array $s, string $schoolId, string $kelasId): void
    {
        $nisn = $s['nisn'] !== '' ? $s['nisn'] : null;
        $gender = in_array(strtoupper($s['jenis_kelamin']), ['L', 'P'], true) ? strtoupper($s['jenis_kelamin']) : null;

        // Cocokkan: NISN lebih dulu (unik nasional), lalu nama + kelas.
        $ada = null;
        if ($nisn) {
            $ada = DB::table('students')->where('nisn', $nisn)->whereNull('deleted_at')->first();
            if ($ada && $ada->school_id !== $schoolId) {
                throw new RuntimeException("Baris {$s['_baris']}: NISN {$nisn} sudah terdaftar di sekolah lain.");
            }
        }
        $ada ??= DB::table('students')->where('school_id', $schoolId)->where('current_classroom_id', $kelasId)
            ->whereRaw('upper(full_name) = upper(?)', [$s['nama_siswa']])->whereNull('deleted_at')->first();

        $data = [
            'full_name' => $s['nama_siswa'], 'nisn' => $nisn, 'gender' => $gender,
            'current_classroom_id' => $kelasId, 'status' => 'aktif', 'updated_at' => now(),
        ];
        if ($ada) {
            DB::table('students')->where('id', $ada->id)->update($data);
            $studentId = $ada->id;
            $this->tambah('siswa diperbarui');
        } else {
            $studentId = (string) Str::uuid();
            DB::table('students')->insert($data + [
                'id' => $studentId, 'school_id' => $schoolId,
                'metadata' => json_encode(['sumber' => 'impor-csv']), 'created_at' => now(),
            ]);
            $this->tambah('siswa dibuat');
        }

        $wa = $s['wa_orang_tua'] !== '' ? substr($s['wa_orang_tua'], 0, 20) : null;
        if ($s['nama_orang_tua'] === '' && ! $wa) {
            return;
        }
        $ortu = [
            'full_name' => $s['nama_orang_tua'] !== '' ? $s['nama_orang_tua'] : 'Orang tua '.$s['nama_siswa'],
            'phone' => $wa, 'whatsapp' => $wa, 'updated_at' => now(),
        ];
        $utama = DB::table('student_guardians')->where('student_id', $studentId)->where('is_primary', true)->value('id');
        if ($utama) {
            DB::table('student_guardians')->where('id', $utama)->update($ortu);
        } else {
            DB::table('student_guardians')->insert($ortu + [
                'id' => (string) Str::uuid(), 'student_id' => $studentId, 'school_id' => $schoolId,
                'relation' => 'wali', 'preferred_channel' => 'telegram',
                'is_primary' => true, 'notify_enabled' => true, 'created_at' => now(),
            ]);
            $this->tambah('orang tua dibuat');
        }
    }

    /**
     * Database BARU: buang 2.084 sekolah contoh migrasi 0020 (NPSN 'SMT…') yang
     * belum punya siswa, beserta akun otomatisnya, dan nonaktifkan akun
     * capdis/disdik bawaan (sandi awalnya tertulis di repo publik).
     */
    private function bersihkanContoh(): void
    {
        $contoh = DB::table('schools as s')->where('s.npsn', 'like', 'SMT%')
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('students as st')->whereColumn('st.school_id', 's.id'))
            ->pluck('s.id');
        foreach ($contoh->chunk(500) as $potong) {
            $users = DB::table('users')->whereIn('school_id', $potong)->pluck('id');
            foreach ($users->chunk(1000) as $u) {
                DB::table('model_has_roles')->where('model_type', 'App\\Models\\User')->whereIn('model_id', $u)->delete();
                DB::table('users')->whereIn('id', $u)->delete();
            }
            DB::table('schools')->whereIn('id', $potong)->delete();
        }
        $this->tambah('sekolah contoh dihapus', $contoh->count());

        $nonaktif = DB::table('users as u')->whereNull('u.school_id')->where('u.is_active', true)
            ->whereExists(fn ($q) => $q->select(DB::raw(1))->from('model_has_roles as m')
                ->join('roles as r', 'r.id', '=', 'm.role_id')
                ->whereColumn('m.model_id', 'u.id')->whereIn('r.name', ['capdis', 'admin_dinas']))
            ->update(['is_active' => false, 'updated_at' => now()]);
        $this->tambah('akun capdis/disdik dinonaktifkan', $nonaktif);
    }
}
