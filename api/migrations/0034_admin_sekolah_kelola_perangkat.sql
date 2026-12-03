-- ==================================================================
-- 0034 : Admin sekolah boleh mendaftarkan, memasangkan, dan mengubah
--        tablet absensi sekolahnya sendiri
--
-- Sebelumnya hanya staff_tu dan superadmin. Sekolah yang tidak punya
-- akun staff TU — mis. sekolah yang datanya diimpor dari Excel, yang
-- hanya punya akun sekolah/admin/kios — tidak bisa memasang tablet
-- sendiri dan harus menunggu superadmin.
--
-- Cakupannya tetap satu sekolah: setiap endpoint perangkat memeriksa
-- user.require_school / resolve_school. Menghapus perangkat (delete_device)
-- tetap hanya superadmin; mencabut token cukup dengan update_device.
-- ==================================================================

INSERT INTO role_has_permissions (role_id, permission_id)
SELECT r.id, p.id
  FROM roles r
  JOIN permissions p ON p.guard_name = 'web'
                    AND p.name IN ('create_device', 'pair_device', 'update_device')
 WHERE r.name = 'admin' AND r.guard_name = 'web'
ON CONFLICT DO NOTHING;

-- SETELAH MIGRASI INI:  php artisan permission:cache-reset
