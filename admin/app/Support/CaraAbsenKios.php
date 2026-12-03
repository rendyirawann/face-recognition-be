<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Halaman kios mana (Wajah / Kartu) yang dipakai sekolah akun yang login.
 *
 * Dasarnya tabel `attendance_method_rules` (migrasi 0033), dengan urutan
 * yang sama dengan recognition::cara_diizinkan di API: kelas > sekolah >
 * semua sekolah > bawaan (semua aktif).
 *
 * Sebuah cara dianggap DIPAKAI bila berlaku untuk minimal satu kelas aktif
 * sekolah itu. Jadi sekolah yang mematikan wajah tetapi membukanya untuk
 * satu kelas tetap mendapat tab Wajah, karena siswa kelas itu masih perlu.
 *
 * Hanya untuk tampilan. Penolakan sesungguhnya tetap di API, per siswa.
 */
class CaraAbsenKios
{
    /**
     * @return array{wajah: bool, kartu: bool}
     *   Semua true bila akun tidak terikat pada tepat satu sekolah
     *   (superadmin, dinas, cabang dinas, akun beberapa sekolah).
     */
    public static function untukPengguna(): array
    {
        $semua = ['wajah' => true, 'kartu' => true];

        $ids = Tenant::schoolIds();
        if ($ids === null || count($ids) !== 1) {
            return $semua;
        }

        return once(fn () => self::untukSekolah($ids[0]));
    }

    /** @return array{wajah: bool, kartu: bool} */
    public static function untukSekolah(string $schoolId): array
    {
        $aturan = DB::table('attendance_method_rules')
            ->where(function ($q) use ($schoolId) {
                $q->whereNull('school_id')->orWhere('school_id', $schoolId);
            })
            ->get(['school_id', 'classroom_id', 'allow_face', 'allow_qr', 'allow_barcode']);

        $ubah = fn ($a) => ['wajah' => (bool) $a->allow_face, 'kartu' => (bool) ($a->allow_qr || $a->allow_barcode)];

        $global = $aturan->first(fn ($a) => $a->school_id === null && $a->classroom_id === null);
        $sekolah = $aturan->first(fn ($a) => $a->school_id !== null && $a->classroom_id === null);
        $diSekolah = $sekolah ? $ubah($sekolah) : ($global ? $ubah($global) : ['wajah' => true, 'kartu' => true]);

        $perKelas = $aturan->filter(fn ($a) => $a->school_id !== null && $a->classroom_id !== null)
            ->keyBy('classroom_id');

        $kelasAktif = DB::table('classrooms')
            ->where('school_id', $schoolId)->where('is_active', true)
            ->pluck('id');

        // Sekolah tanpa kelas aktif: aturan sekolah saja.
        if ($kelasAktif->isEmpty()) {
            return $diSekolah;
        }

        $hasil = ['wajah' => false, 'kartu' => false];
        foreach ($kelasAktif as $id) {
            $berlaku = isset($perKelas[$id]) ? $ubah($perKelas[$id]) : $diSekolah;
            $hasil['wajah'] = $hasil['wajah'] || $berlaku['wajah'];
            $hasil['kartu'] = $hasil['kartu'] || $berlaku['kartu'];
            if ($hasil['wajah'] && $hasil['kartu']) {
                break;
            }
        }

        // Aturan menjamin minimal satu cara aktif, tetapi bila datanya
        // ganjil jangan sampai kedua halaman hilang.
        return ($hasil['wajah'] || $hasil['kartu']) ? $hasil : ['wajah' => true, 'kartu' => true];
    }
}
