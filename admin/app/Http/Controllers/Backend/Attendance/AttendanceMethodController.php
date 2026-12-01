<?php

namespace App\Http\Controllers\Backend\Attendance;

use App\Http\Controllers\Controller;
use App\Models\Classroom;
use App\Models\School;
use App\Support\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Pengaturan cara absen: wajah / QR / barcode, per cakupan.
 *
 * Tabel `attendance_method_rules` (migrasi 0033). Yang paling spesifik
 * menang: kelas > sekolah > semua sekolah > bawaan (semua aktif). API
 * menegakkannya per siswa menurut KELAS SISWA (recognition::cara_diizinkan);
 * halaman ini hanya menulis aturannya dan menampilkan akibatnya.
 */
class AttendanceMethodController extends Controller implements HasMiddleware
{
    private const NOL = '00000000-0000-0000-0000-000000000000';

    public static function middleware(): array
    {
        return ['auth', new Middleware('can:manage_attendance_method')];
    }

    public function index(Request $request): View
    {
        $schoolId = Tenant::currentSchoolId($request->query('school_id'));
        $global = $this->aturan(null, null);
        $sekolah = $schoolId ? $this->aturan($schoolId, null) : null;

        $kelas = collect();
        if ($schoolId) {
            $perKelas = DB::table('attendance_method_rules')
                ->where('school_id', $schoolId)->whereNotNull('classroom_id')
                ->get()->keyBy('classroom_id');

            $kelas = Classroom::where('school_id', $schoolId)
                ->where('is_active', true)
                ->orderBy('grade_level')->orderBy('name')
                ->get(['id', 'name'])
                ->map(function ($c) use ($perKelas, $sekolah, $global) {
                    [$berlaku, $sumber] = $this->efektif($perKelas->get($c->id), $sekolah, $global);

                    return (object) [
                        'id' => $c->id,
                        'name' => $c->name,
                        'aturan_kelas' => $perKelas->get($c->id),
                        'berlaku' => $berlaku,
                        'sumber' => $sumber,
                    ];
                });
        }

        [$berlakuSekolah, $sumberSekolah] = $this->efektif(null, $sekolah, $global);

        return view('backend.attendance.methods', [
            'schoolId' => $schoolId,
            'school' => $schoolId ? School::find($schoolId) : null,
            'schools' => Tenant::isProvinceScope() ? Tenant::selectableSchools() : collect(),
            'bolehGlobal' => Tenant::isProvinceScope(),
            'global' => $global,
            'sekolah' => $sekolah,
            'berlakuSekolah' => $berlakuSekolah,
            'sumberSekolah' => $sumberSekolah,
            'kelas' => $kelas,
        ]);
    }

    /** Buat atau ubah aturan untuk satu cakupan (atau beberapa kelas sekaligus). */
    public function simpan(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'cakupan' => ['required', 'in:global,sekolah,kelas'],
            'school_id' => ['nullable', 'uuid'],
            'classroom_ids' => ['nullable', 'array'],
            'classroom_ids.*' => ['uuid'],
            'allow_face' => ['nullable', 'boolean'],
            'allow_qr' => ['nullable', 'boolean'],
            'allow_barcode' => ['nullable', 'boolean'],
        ]);

        $nilai = [
            'allow_face' => (bool) ($data['allow_face'] ?? false),
            'allow_qr' => (bool) ($data['allow_qr'] ?? false),
            'allow_barcode' => (bool) ($data['allow_barcode'] ?? false),
        ];
        if (! in_array(true, $nilai, true)) {
            throw ValidationException::withMessages([
                'allow_face' => 'Minimal satu cara absen harus aktif. Kalau semua dimatikan, siswa tidak bisa absen sama sekali.',
            ]);
        }

        foreach ($this->cakupan($data) as [$schoolId, $classroomId]) {
            $this->tulis($schoolId, $classroomId, $nilai, $request->user()?->id);
        }

        activity()->causedBy($request->user())
            ->withProperties(['cakupan' => $data['cakupan'], 'school_id' => $data['school_id'] ?? null,
                'classroom_ids' => $data['classroom_ids'] ?? [], 'nilai' => $nilai])
            ->log('Mengubah aturan cara absen');

        return back()->with('success', 'Aturan cara absen disimpan dan langsung berlaku di semua tablet.');
    }

    /** Hapus aturan satu cakupan: cakupan itu kembali mengikuti aturan di atasnya. */
    public function hapus(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'cakupan' => ['required', 'in:global,sekolah,kelas'],
            'school_id' => ['nullable', 'uuid'],
            'classroom_ids' => ['nullable', 'array'],
            'classroom_ids.*' => ['uuid'],
        ]);

        foreach ($this->cakupan($data) as [$schoolId, $classroomId]) {
            $this->kueri($schoolId, $classroomId)->delete();
        }

        activity()->causedBy($request->user())
            ->withProperties($data)->log('Menghapus aturan cara absen');

        return back()->with('success', 'Aturan dihapus. Cakupan itu kini mengikuti aturan di atasnya.');
    }

    // =================================================================

    /**
     * Pasangan [school_id, classroom_id] yang ditulis, setelah izin diperiksa.
     *
     * @return list<array{0: ?string, 1: ?string}>
     */
    private function cakupan(array $data): array
    {
        if ($data['cakupan'] === 'global') {
            // Aturan semua sekolah hanya untuk tingkat dinas: admin satu
            // sekolah tidak boleh mengubah sekolah lain.
            abort_unless(Tenant::isProvinceScope(), 403, 'Aturan semua sekolah hanya dapat diubah oleh dinas/superadmin.');

            return [[null, null]];
        }

        $schoolId = $data['school_id'] ?? null;
        if (! $schoolId) {
            throw ValidationException::withMessages(['school_id' => 'Pilih sekolah lebih dulu.']);
        }
        Tenant::authorizeSchool($schoolId);

        if ($data['cakupan'] === 'sekolah') {
            return [[$schoolId, null]];
        }

        $ids = array_values(array_unique($data['classroom_ids'] ?? []));
        if ($ids === []) {
            throw ValidationException::withMessages(['classroom_ids' => 'Pilih minimal satu kelas.']);
        }
        $sah = Classroom::whereIn('id', $ids)->where('school_id', $schoolId)->count();
        if ($sah !== count($ids)) {
            throw ValidationException::withMessages(['classroom_ids' => 'Ada kelas yang bukan milik sekolah ini.']);
        }

        return array_map(fn ($id) => [$schoolId, $id], $ids);
    }

    private function kueri(?string $schoolId, ?string $classroomId)
    {
        return DB::table('attendance_method_rules')
            ->whereRaw('COALESCE(school_id, ?::uuid) = ?::uuid', [self::NOL, $schoolId ?? self::NOL])
            ->whereRaw('COALESCE(classroom_id, ?::uuid) = ?::uuid', [self::NOL, $classroomId ?? self::NOL]);
    }

    private function aturan(?string $schoolId, ?string $classroomId): ?object
    {
        return $this->kueri($schoolId, $classroomId)->first();
    }

    private function tulis(?string $schoolId, ?string $classroomId, array $nilai, ?string $userId): void
    {
        $ada = $this->kueri($schoolId, $classroomId)->exists();
        $baris = $nilai + ['updated_by' => $userId, 'updated_at' => now()];
        if ($ada) {
            $this->kueri($schoolId, $classroomId)->update($baris);
        } else {
            DB::table('attendance_method_rules')->insert($baris + [
                'school_id' => $schoolId,
                'classroom_id' => $classroomId,
                'created_at' => now(),
            ]);
        }
    }

    /**
     * Aturan yang berlaku dan asalnya. Urutan HARUS sama dengan
     * recognition::cara_diizinkan di API.
     *
     * @return array{0: array{wajah: bool, qr: bool, barcode: bool}, 1: string}
     */
    private function efektif(?object $kelas, ?object $sekolah, ?object $global): array
    {
        foreach ([[$kelas, 'Kelas'], [$sekolah, 'Sekolah'], [$global, 'Semua sekolah']] as [$a, $asal]) {
            if ($a) {
                return [['wajah' => (bool) $a->allow_face, 'qr' => (bool) $a->allow_qr, 'barcode' => (bool) $a->allow_barcode], $asal];
            }
        }

        return [['wajah' => true, 'qr' => true, 'barcode' => true], 'Bawaan'];
    }
}
