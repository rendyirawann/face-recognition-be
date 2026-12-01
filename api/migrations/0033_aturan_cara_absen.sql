-- ==================================================================
-- 0033 : Aturan cara absen (wajah / QR / barcode) per cakupan
--
-- Sekolah memilih cara absen mana yang boleh dipakai. Cara yang tidak
-- aktif DITOLAK oleh API, bukan sekadar disembunyikan di layar.
--
-- CAKUPAN (yang paling spesifik menang):
--   school_id NULL, classroom_id NULL  -> semua sekolah
--   school_id X,    classroom_id NULL  -> seluruh kelas di sekolah X
--   school_id X,    classroom_id Y     -> kelas Y saja
-- Tanpa aturan apa pun: semua cara aktif (perilaku sebelum migrasi ini).
--
-- Kelas yang dipakai adalah KELAS SISWA, bukan kelas tempat tablet:
-- siswa X TKJ 1 yang absen di tablet gerbang tetap mengikuti aturan
-- X TKJ 1.
--
-- Minimal satu cara harus aktif. Aturan yang mematikan semuanya membuat
-- siswa mustahil absen, dan itu hampir pasti salah klik, bukan kebijakan.
-- ==================================================================

CREATE TABLE IF NOT EXISTS attendance_method_rules (
    id            UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    school_id     UUID REFERENCES schools(id) ON DELETE CASCADE,
    classroom_id  UUID REFERENCES classrooms(id) ON DELETE CASCADE,
    allow_face    BOOLEAN NOT NULL DEFAULT TRUE,
    allow_qr      BOOLEAN NOT NULL DEFAULT TRUE,
    allow_barcode BOOLEAN NOT NULL DEFAULT TRUE,
    updated_by    UUID,
    created_at    TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    updated_at    TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    CONSTRAINT aturan_kelas_perlu_sekolah CHECK (classroom_id IS NULL OR school_id IS NOT NULL),
    CONSTRAINT aturan_minimal_satu_cara  CHECK (allow_face OR allow_qr OR allow_barcode)
);

-- Satu aturan per cakupan. COALESCE karena NULL tidak pernah dianggap sama
-- oleh indeks unik biasa — tanpa ini "semua sekolah" bisa tercatat dua kali.
CREATE UNIQUE INDEX IF NOT EXISTS attendance_method_rules_cakupan_uq
    ON attendance_method_rules (
        COALESCE(school_id, '00000000-0000-0000-0000-000000000000'::uuid),
        COALESCE(classroom_id, '00000000-0000-0000-0000-000000000000'::uuid)
    );

INSERT INTO permissions (name, category, guard_name, created_at, updated_at)
VALUES ('manage_attendance_method', 'Absensi', 'web', NOW(), NOW())
ON CONFLICT (name, guard_name) DO UPDATE SET category = EXCLUDED.category;

INSERT INTO role_has_permissions (role_id, permission_id)
SELECT r.id, p.id
  FROM roles r
  JOIN permissions p ON p.name = 'manage_attendance_method' AND p.guard_name = 'web'
 WHERE r.guard_name = 'web'
   AND r.name IN ('superadmin', 'admin_dinas', 'admin', 'sekolah')
ON CONFLICT DO NOTHING;

-- SETELAH MIGRASI INI:  php artisan permission:cache-reset
