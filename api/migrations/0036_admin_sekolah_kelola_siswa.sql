-- ==================================================================
-- 0036 : Admin sekolah mengurus akun aplikasi, orang tua, dan impor siswa
--
-- Izin ini sebelumnya hanya milik staff_tu (dan kepala_sekolah untuk
-- dua di antaranya). Sekolah yang datanya diimpor dari Excel hanya
-- punya akun sekolah/admin/kios/guru, sehingga tidak ada yang bisa:
--   * membuat akun aplikasi siswa & orang tua (Akun Siswa Massal),
--   * menambah orang tua atau membuat tautan Telegram di detail siswa,
--   * mengimpor siswa.
-- Guru BK di SMP berperan admin (docs/AKUN.md) dan justru dialah yang
-- mengurus orang tua. Cakupan tetap satu sekolah (Tenant / API).
-- ==================================================================

INSERT INTO role_has_permissions (role_id, permission_id)
SELECT r.id, p.id
  FROM roles r
  JOIN permissions p ON p.guard_name = 'web'
                    AND p.name IN ('manage_app_account', 'manage_guardian', 'import_student')
 WHERE r.name = 'admin' AND r.guard_name = 'web'
ON CONFLICT DO NOTHING;

-- SETELAH MIGRASI INI:  php artisan permission:cache-reset
