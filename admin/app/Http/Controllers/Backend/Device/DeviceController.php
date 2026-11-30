<?php

namespace App\Http\Controllers\Backend\Device;

use App\Http\Controllers\Controller;
use App\Models\Classroom;
use App\Models\Device;
use App\Services\AbsensiApi;
use App\Support\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;

/**
 * Tablet kios di sekolah.
 *
 * Pembuatan perangkat dan kode pairing dilakukan lewat API Rust — token dan
 * kunci HMAC harus dihasilkan di sana agar dashboard tidak pernah menyimpan
 * atau bahkan melihat bentuk mentahnya lebih lama dari satu tampilan.
 */
class DeviceController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            'auth',
            new Middleware('can:view_device', only: ['index', 'show', 'classrooms']),
            new Middleware('can:create_device', only: ['store']),
            new Middleware('can:update_device', only: ['update', 'revoke']),
            new Middleware('can:pair_device', only: ['pairingCode']),
            new Middleware('can:delete_device', only: ['destroy']),
        ];
    }

    public function index(Request $request): View
    {
        $schoolId = Tenant::currentSchoolId($request->query('school_id'));

        $devices = Device::query()
            ->when($schoolId, fn ($q) => $q->where('school_id', $schoolId))
            ->with(['school:id,name', 'classroom:id,name'])
            ->orderBy('code')
            ->get();

        return view('backend.device.index', [
            'devices' => $devices,
            'schoolId' => $schoolId,
            'schools' => Tenant::isProvinceScope() ? Tenant::selectableSchools() : collect(),
            'classrooms' => $this->classroomOptions($schoolId),
            'placements' => Device::PLACEMENTS,
            'modes' => Device::MODES,
            'stats' => [
                'total' => $devices->count(),
                'online' => $devices->where('is_online', true)->count(),
                'unpaired' => $devices->where('is_paired', false)->count(),
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'school_id' => ['required', 'exists:schools,id'],
            // Boleh kosong: dibuat otomatis di bawah.
            'code' => ['nullable', 'string', 'min:3', 'max:40', 'unique:devices,code'],
            'name' => ['nullable', 'string', 'min:3', 'max:120'],
            'placement' => ['required', 'in:'.implode(',', Device::PLACEMENTS_FORM)],
            'classroom_ids' => ['nullable', 'array'],
            'classroom_ids.*' => ['uuid', 'exists:classrooms,id'],
            'mode' => ['required', 'in:'.implode(',', Device::MODES)],
        ], [], [
            'code' => 'kode perangkat',
            'name' => 'nama perangkat',
        ]);

        Tenant::authorizeSchool($data['school_id']);

        // Tablet di dalam kelas harus tahu kelasnya: daftar siswa yang
        // diunduh dibatasi ke kelas itu, dan arah scan mengikuti aturannya.
        // Gerbang dan kantor melayani semua kelas; hanya tablet kelas yang
        // memilih kelas, dan boleh lebih dari satu.
        $data['classroom_ids'] = $data['placement'] === 'classroom'
            ? array_values(array_unique($data['classroom_ids'] ?? []))
            : [];
        if ($data['placement'] === 'classroom' && $data['classroom_ids'] === []) {
            return back()->withInput()->withErrors([
                'classroom_ids' => 'Tablet di ruang kelas wajib memilih minimal satu kelas.',
            ]);
        }

        $this->lengkapiKodeNama($data);

        $result = AbsensiApi::make()->createDevice(AbsensiApi::tokenFromSession(), $data);

        if (! $result['success']) {
            return back()->withInput()->withErrors($result['errors'] ?: ['code' => $result['message']]);
        }

        $payload = $result['data'] ?? [];

        // Kode pairing hanya berguna sebentar, jadi ditampilkan sekali lewat
        // flash session dan tidak disimpan di mana pun.
        return back()
            ->with('success', $result['message'])
            ->with('pairing', [
                'device_code' => $payload['code'] ?? $data['code'],
                'pairing_code' => $payload['pairing_code'] ?? null,
                'expires_at' => $payload['expires_at'] ?? null,
            ]);
    }

    public function update(Request $request, Device $device): RedirectResponse
    {
        Tenant::authorizeSchool($device->school_id);

        $data = $request->validate([
            'name' => ['required', 'string', 'min:3', 'max:120'],
            // Penempatan lama (mis. mobile) tetap boleh dipertahankan.
            'placement' => ['required', 'in:'.implode(',', array_unique([...Device::PLACEMENTS_FORM, $device->placement]))],
            'classroom_ids' => ['nullable', 'array'],
            'classroom_ids.*' => ['uuid', 'exists:classrooms,id'],
            'mode' => ['required', 'in:'.implode(',', Device::MODES)],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $kelas = $data['placement'] === 'classroom'
            ? array_values(array_unique($data['classroom_ids'] ?? []))
            : [];
        if ($data['placement'] === 'classroom' && $kelas === []) {
            return back()->withErrors([
                'classroom_ids' => 'Tablet di ruang kelas wajib memilih minimal satu kelas.',
            ]);
        }
        $jumlahSah = Classroom::whereIn('id', $kelas)->where('school_id', $device->school_id)->count();
        if ($jumlahSah !== count($kelas)) {
            return back()->withErrors(['classroom_ids' => 'Ada kelas yang bukan milik sekolah perangkat ini.']);
        }

        $device->update([
            'name' => $data['name'],
            'placement' => $data['placement'],
            'mode' => $data['mode'],
            'is_active' => (bool) ($data['is_active'] ?? false),
            // Kolom lama: terisi hanya bila tepat satu kelas (lihat migrasi 0031).
            'classroom_id' => count($kelas) === 1 ? $kelas[0] : null,
        ]);
        // uuid[] ditulis sebagai literal array PostgreSQL.
        DB::table('devices')->where('id', $device->id)
            ->update(['classroom_ids' => '{'.implode(',', $kelas).'}']);

        return back()->with('success', "Perangkat {$device->code} diperbarui.");
    }

    public function pairingCode(Device $device): RedirectResponse
    {
        Tenant::authorizeSchool($device->school_id);

        $result = AbsensiApi::make()->regeneratePairingCode(
            AbsensiApi::tokenFromSession(),
            $device->id
        );

        if (! $result['success']) {
            return back()->withErrors(['device' => $result['message']]);
        }

        $payload = $result['data'] ?? [];

        return back()
            ->with('success', $result['message'])
            ->with('pairing', [
                'device_code' => $device->code,
                'pairing_code' => $payload['pairing_code'] ?? null,
                'expires_at' => $payload['expires_at'] ?? null,
            ]);
    }

    public function revoke(Device $device): RedirectResponse
    {
        Tenant::authorizeSchool($device->school_id);

        $result = AbsensiApi::make()->revokeDevice(AbsensiApi::tokenFromSession(), $device->id);

        return $result['success']
            ? back()->with('success', "Token {$device->code} dicabut. Tablet harus dipasangkan ulang.")
            : back()->withErrors(['device' => $result['message']]);
    }

    public function show(Device $device): View
    {
        Tenant::authorizeSchool($device->school_id);

        return view('backend.device.show', [
            'device' => $device->load('school:id,name', 'classroom:id,name'),
            'heartbeats' => \Illuminate\Support\Facades\DB::table('device_heartbeats')
                ->where('device_id', $device->id)
                ->orderByDesc('reported_at')
                ->limit(50)
                ->get(),
            // Statistik scan hari ini — bukti perangkat benar-benar dipakai,
            // bukan hanya online.
            'todayScans' => \Illuminate\Support\Facades\DB::table('attendance_events')
                ->where('device_id', $device->id)
                ->whereRaw("occurred_at >= CURRENT_DATE")
                ->selectRaw("
                    COUNT(*) AS total,
                    COUNT(*) FILTER (WHERE outcome = 'accepted') AS accepted,
                    COUNT(*) FILTER (WHERE outcome = 'rejected') AS rejected,
                    COUNT(*) FILTER (WHERE event_type = 'unknown') AS unknown,
                    ROUND(AVG(latency_ms)) AS avg_latency
                ")
                ->first(),
        ]);
    }

    public function destroy(Device $device): RedirectResponse
    {
        Tenant::authorizeSchool($device->school_id);

        $code = $device->code;
        $device->update([
            'is_active' => false,
            'token_revoked_at' => now(),
            'pairing_code' => null,
        ]);
        $device->delete();

        return back()->with('success', "Perangkat {$code} dihapus dan tokennya dicabut.");
    }

    /**
     * Isi kode dan nama perangkat yang dikosongkan.
     *
     * Kode: <NPSN>-<GERBANG|KELAS|KANTOR>-<nomor urut 2 digit>, mis.
     * 10258745-GERBANG-01. Nomor dihitung dari tabel apa adanya — termasuk
     * perangkat yang sudah dihapus, karena kolom `code` unik untuk
     * selamanya dan kode lama tidak boleh dipakai ulang.
     *
     * Nama: "Tablet Gerbang 1", atau "Tablet Kelas X IPA 1, X IPA 2".
     */
    private function lengkapiKodeNama(array &$data): void
    {
        $label = ['gate' => 'GERBANG', 'classroom' => 'KELAS', 'office' => 'KANTOR'][$data['placement']] ?? 'TABLET';
        $npsn = DB::table('schools')->where('id', $data['school_id'])->value('npsn') ?: 'SEKOLAH';
        $awalan = strtoupper($npsn.'-'.$label.'-');

        $nomor = 1;
        if (empty($data['code'])) {
            $terpakai = DB::table('devices')->where('code', 'like', $awalan.'%')->pluck('code')->all();
            while (in_array($awalan.str_pad((string) $nomor, 2, '0', STR_PAD_LEFT), $terpakai, true)) {
                $nomor++;
            }
            $data['code'] = $awalan.str_pad((string) $nomor, 2, '0', STR_PAD_LEFT);
        }

        if (empty($data['name'])) {
            if ($data['placement'] === 'classroom' && ! empty($data['classroom_ids'])) {
                $kelas = Classroom::whereIn('id', $data['classroom_ids'])->orderBy('name')->pluck('name');
                $data['name'] = mb_substr('Tablet Kelas '.$kelas->implode(', '), 0, 120);
            } else {
                $data['name'] = 'Tablet '.ucfirst(strtolower($label)).' '.$nomor;
            }
        }
    }

    /** Daftar kelas aktif satu sekolah, untuk pilihan kelas di formulir. */
    public function classrooms(Request $request): JsonResponse
    {
        $schoolId = (string) $request->query('school_id');
        Tenant::authorizeSchool($schoolId);

        return response()->json($this->classroomOptions($schoolId)
            ->map(fn ($c) => ['id' => $c->id, 'text' => $c->name])->values());
    }

    private function classroomOptions(?string $schoolId)
    {
        if (! $schoolId) {
            return collect();
        }

        return Classroom::where('school_id', $schoolId)
            ->where('is_active', true)
            ->orderBy('grade_level')
            ->orderBy('name')
            ->get(['id', 'name']);
    }
}
